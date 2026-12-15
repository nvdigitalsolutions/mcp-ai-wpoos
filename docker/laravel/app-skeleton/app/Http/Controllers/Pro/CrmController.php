<?php

namespace App\Http\Controllers\Pro;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Nvoos\Core\Application\Crm\ContactTimeline;
use Nvoos\Core\Application\Crm\AssociationService;
use Nvoos\Core\Domain\Contract\CampaignStoreInterface;
use Nvoos\Core\Domain\Contract\DndStoreInterface;
use Nvoos\Core\Domain\Contract\SegmentStoreInterface;
use Nvoos\Core\Domain\Crm\Campaign;
use Nvoos\Core\Domain\Crm\DndState;
use Nvoos\Core\Domain\Crm\SegmentRule;
use Nvoos\Laravel\Adapter\CrmContactDirectory;

/**
 * CRM surfaces the console's `#/crm` pages consume — Proposal 195 S5.
 *
 * Mirrors the WordPress controller's response shapes because the SPA is the
 * contract: lists are bare `{items,total,page,per_page}` envelopes, single
 * records are bare rows, and the segment/campaign endpoints are tool envelopes
 * (`{success, data:{…}}`) because the console's clients for those two parse the
 * tool shape.
 *
 * Reads go through {@see CrmContactDirectory}; persistence goes through the
 * shared contract stores, so the tools and this controller cannot disagree
 * about a campaign's state or a segment's definition.
 *
 * The inbox can read messages this runtime has ingested, but it cannot send:
 * there is no channel transport here, and a reply endpoint that invented one
 * would bypass consent, DNC, the send window and deliverability — all of which
 * live in the WordPress channel tools. Reply therefore answers an explicit
 * capability error, which the console renders as a gate rather than a failure.
 */
class CrmController
{
    public function __construct(
        private readonly CrmContactDirectory $directory,
        private readonly SegmentStoreInterface $segments,
        private readonly CampaignStoreInterface $campaigns,
        private readonly ContactTimeline $timeline,
        private readonly DndStoreInterface $dnd,
        private readonly AssociationService $associations,
    ) {
    }

    	// ── Contacts ──────────────────────────────────────────────────────────

    	/**
    	 * `GET /crm/overview` — the CRM home aggregate.
    	 *
    	 * One request backs the cockpit: unread conversations, tasks due, deal
    	 * value and stalled deals, campaign attention, the stage breakdown and a
    	 * short activity feed. The card numbers and the lists they deep-link to
    	 * share the directory's predicates, so they reconcile by construction.
    	 */
    	public function overview(Request $request): JsonResponse
    	{
    		$staleDays = min(365, max(1, (int) $request->query('stale_days', 14)));
    		$windowDays = min(30, max(1, (int) $request->query('window_days', 7)));

    		$deals = $this->directory->dealMetrics($staleDays);

    		return response()->json(
    			array(
    				'generated_at' => Carbon::now()->toIso8601ZuluString(),
    				'stale_days' => $staleDays,
    				'window_days' => $windowDays,
    				'unread' => $this->directory->unreadCount($this->userId($request)),
    				'tasks' => $this->directory->taskMetrics($windowDays),
    				'deals' => array(
    					'open' => $deals['open'],
    					'pipeline_value' => $deals['pipeline_value'],
    					'weighted_value' => $deals['weighted_value'],
    					'stale' => $deals['stale_count'],
    					'stale_items' => $deals['stale'],
    				),
    				'campaigns' => $this->campaignMetrics(),
    				'pipeline' => $this->directory->pipeline(),
    				'recent' => $this->directory->recentActivity(8),
    			)
    		);
    	}

    /**
     * `GET /crm/contacts`.
     */
    public function contacts(Request $request): JsonResponse
    {
        return response()->json($this->directory->listing('lead', $this->listArgs($request)));
    }

    /**
     * `GET /crm/contacts/{id}`.
     */
    public function contact(int $id): JsonResponse
    {
        $contact = $this->directory->find('lead', $id);

        return null === $contact ? $this->notFound('Contact not found.') : response()->json($contact);
    }

    /**
     * `GET /crm/contacts/{id}/timeline`.
     */
    public function contactTimeline(Request $request, int $id): JsonResponse
    {
        $contact = $this->directory->find('lead', $id);

        if (null === $contact) {
            return $this->notFound('Contact not found.');
        }

        		$page = $this->timeline->get(
        			$id,
        			array(
        				'types' => $this->csv($request->query('types')),
        				'channels' => $this->csv($request->query('channels')),
        				'direction' => (string) $request->query('direction', 'all'),
        				'date_from' => (string) $request->query('date_from', ''),
        				'date_to' => (string) $request->query('date_to', ''),
        				'cursor' => (string) $request->query('cursor', ''),
        				'limit' => (int) $request->query('limit', ContactTimeline::DEFAULT_LIMIT),
        			)
        		);

        		// The page carries the aggregate; the contact id is the controller's to
        		// add because one page can be built for a contact the aggregator never
        		// echoes back.
        		return response()->json(array_merge(array('contact_id' => $id), $page->toArray()));
    }

    /**
     * `GET /crm/contacts/{id}/attribution`.
     */
    public function contactAttribution(int $id): JsonResponse
    {
        $attribution = $this->directory->attribution($id);

        return null === $attribution ? $this->notFound('Contact not found.') : response()->json($attribution);
    }

    /**
     * `GET /crm/contacts/{id}/deals`.
     */
    public function contactDeals(int $id): JsonResponse
    {
        $contact = $this->directory->find('lead', $id);

        if (null === $contact) {
            return $this->notFound('Contact not found.');
        }

        $items = $this->directory->contactDeals($id);

        return response()->json(
            array(
                'items' => $items,
                'total' => count($items),
            )
        );
    }

    // ── Do not disturb ───────────────────────────────────────────────────

    /**
     * `GET /crm/contacts/{id}/dnd`.
     */
    public function contactDnd(int $id): JsonResponse
    {
        if (null === $this->directory->find('lead', $id)) {
            return $this->notFound('Contact not found.');
        }

        $stored = $this->dnd->get($id);
        $state  = $stored ?? DndState::unrecorded();

        return response()->json(array_merge(
            array(
                'contact_id'    => $id,
                'record_exists' => null !== $stored,
            ),
            $state->toArray()
        ));
    }

    /**
     * `PUT /crm/contacts/{id}/dnd`.
     */
    public function setContactDnd(Request $request, int $id): JsonResponse
    {
        if (null === $this->directory->find('lead', $id)) {
            return $this->notFound('Contact not found.');
        }

        $channels = $request->input('channels', array());

        try {
            $state = DndState::blocked(
                (string) $request->input('scope', DndState::SCOPE_GLOBAL),
                (string) $request->input('direction', DndState::DIRECTION_BOTH),
                is_array($channels) ? $channels : array(),
                (string) $request->input('reason_code', ''),
                (string) $request->input('note', ''),
                (int) ( $request->user()?->getAuthIdentifier() ?? 0 )
            );
        } catch (\InvalidArgumentException $exception) {
            return $this->invalid('validation_failed', $exception->getMessage());
        }

        $stored = $this->dnd->save($id, $state);

        return response()->json(array_merge(array('contact_id' => $id), $stored->toArray()));
    }

    /**
     * `DELETE /crm/contacts/{id}/dnd`.
     */
    public function clearContactDnd(Request $request, int $id): JsonResponse
    {
        if (null === $this->directory->find('lead', $id)) {
            return $this->notFound('Contact not found.');
        }

        $state = $this->dnd->save($id, DndState::clear((int) ( $request->user()?->getAuthIdentifier() ?? 0 )));

        return response()->json(array_merge(array('contact_id' => $id), $state->toArray()));
    }
    // ── Associations ──────────────────────────────────────────────────────

    /**
     * `GET /crm/{type}/{id}/associations`.
     */
    public function associations(Request $request, string $type, int $id): JsonResponse
    {
        $relation = (string) $request->query('relation', '');

        try {
            $outgoing = $this->associations->edges($type, $id, $relation);
            $incoming = $this->associations->incoming($type, $id, $relation);
        } catch (\InvalidArgumentException $exception) {
            return $this->invalid('validation_failed', $exception->getMessage());
        }

        return response()->json(array(
            'type' => $type,
            'id' => $id,
            'items' => $outgoing,
            'incoming' => $incoming,
            'total' => count($outgoing) + count($incoming),
        ));
    }

    /**
     * `POST /crm/associations`.
     */
    public function linkAssociation(Request $request): JsonResponse
    {
        $meta = $request->input('meta', array());

        try {
            $edge = $this->associations->link(
                (string) $request->input('from_type', ''),
                (int) $request->input('from_id', 0),
                (string) $request->input('to_type', ''),
                (int) $request->input('to_id', 0),
                (string) $request->input('relation', ''),
                is_array($meta) ? $meta : array()
            );
        } catch (\InvalidArgumentException $exception) {
            return $this->invalid('validation_failed', $exception->getMessage());
        }

        return response()->json(array('association' => $edge));
    }

    /**
     * `POST /crm/associations/unlink`.
     */
    public function unlinkAssociation(Request $request): JsonResponse
    {
        try {
            $deleted = $this->associations->unlink(
                (string) $request->input('from_type', ''),
                (int) $request->input('from_id', 0),
                (string) $request->input('to_type', ''),
                (int) $request->input('to_id', 0),
                (string) $request->input('relation', '')
            );
        } catch (\InvalidArgumentException $exception) {
            return $this->invalid('validation_failed', $exception->getMessage());
        }

        return response()->json(array('deleted' => $deleted));
    }
    // ── Companies ─────────────────────────────────────────────────────────

    /**
     * `GET /crm/companies`.
     */
    public function companies(Request $request): JsonResponse
    {
        return response()->json($this->directory->listing('company', $this->listArgs($request)));
    }

    /**
     * `GET /crm/companies/{id}`.
     */
    public function company(int $id): JsonResponse
    {
        $company = $this->directory->find('company', $id);

        return null === $company ? $this->notFound('Company not found.') : response()->json($company);
    }

    // ── Deals ─────────────────────────────────────────────────────────────

    /**
     * `GET /crm/deals`.
     */
    	public function deals(Request $request): JsonResponse
    	{
    		$view = (string) $request->query('view', '');

    		if (in_array($view, array('open', 'stale'), true)) {
    			$staleDays = min(365, max(1, (int) $request->query('stale_days', 14)));

    			return response()->json(
    				$this->directory->dealListing($this->listArgs($request), $view, $staleDays)
    			);
    		}

    		return response()->json($this->directory->listing('deal', $this->listArgs($request)));
    	}

    /**
     * `GET /crm/deals/{id}`.
     */
    public function deal(int $id): JsonResponse
    {
        $deal = $this->directory->findDealWithHistory($id);

        return null === $deal ? $this->notFound('Deal not found.') : response()->json($deal);
    }

    /**
     * `POST /crm/deals/{id}/stage`.
     */
    public function moveStage(Request $request, int $id): JsonResponse
    {
        $stage = trim((string) $request->input('stage', ''));

        if ('' === $stage) {
            return $this->invalid('invalid_stage', 'A target stage is required.');
        }

        $result = $this->directory->moveDealStage($id, $stage, $this->userId($request), 'tool');

        if (! $result['ok']) {
            return 'invalid_stage' === ($result['code'] ?? '')
                ? $this->invalid('invalid_stage', (string) ($result['message'] ?? 'Invalid stage.'))
                : $this->notFound((string) ($result['message'] ?? 'Deal not found.'));
        }

        $deal = $this->directory->findDealWithHistory($id);

        return response()->json(null === $deal ? array() : $deal);
    }

    /**
     * `GET /crm/pipeline`.
     */
    public function pipeline(): JsonResponse
    {
        return response()->json($this->directory->pipeline());
    }

    // ── Inbox ─────────────────────────────────────────────────────────────

    /**
     * `GET /crm/conversations`.
     */
    public function conversations(Request $request): JsonResponse
    {
        return response()->json(
            $this->directory->conversations(
                array(
                    'search' => (string) $request->query('search', ''),
                    'channel' => (string) $request->query('channel', ''),
                    'page' => (int) $request->query('page', 1),
                    'per_page' => (int) $request->query('per_page', 50),
                ),
                $this->userId($request)
            )
        );
    }

    /**
     * `GET /crm/conversations/{id}/messages`.
     */
    public function messages(Request $request, int $id): JsonResponse
    {
        $contact = $this->directory->find('lead', $id);

        if (null === $contact) {
            return $this->notFound('Contact not found.');
        }

        $items = $this->directory->messages(
            $id,
            (string) $request->query('channel', ''),
            (int) $request->query('limit', 50)
        );

        return response()->json(
            array(
                'contact_id' => $id,
                'items' => $items,
                'total' => count($items),
            )
        );
    }

    /**
     * `POST /crm/conversations/{id}/reply`.
     *
     * No transport is bound on this runtime, and inventing one here would
     * bypass the gate that owns consent, DNC, the send window and
     * deliverability. The console reads the capability error as a gate.
     */
    public function reply(int $id): JsonResponse
    {
        $message = 'Replying from the inbox needs a channel transport, which this runtime does not bind yet.';

        return response()->json(
            array(
                'success' => false,
                'ok' => false,
                'message' => $message,
                'code' => 'channel_transport_unavailable',
                'data' => array(
                    'gate' => array(
                        'code' => 'channel_transport_unavailable',
                        'codes' => array(),
                        'reasons' => array(
                            array(
                                'code' => 'channel_transport_unavailable',
                                'detail' => $message,
                            ),
                        ),
                        'template_available' => false,
                    ),
                ),
            ),
            501
        );
    }

    /**
     * `POST /crm/conversations/{id}/seen`.
     */
    public function seen(Request $request, int $id): JsonResponse
    {
        $channel = (string) $request->input('channel', '');

        if ('' === $channel) {
            return $this->invalid('invalid_channel', 'A channel is required.');
        }

        $this->directory->markSeen($id, $channel, $this->userId($request));

        return response()->json(
            array(
                'unread' => $this->directory->unreadCount($this->userId($request)),
            )
        );
    }

    /**
     * `GET /crm/inbox/unread`.
     */
    public function unread(Request $request): JsonResponse
    {
        return response()->json(
            array(
                'unread' => $this->directory->unreadCount($this->userId($request)),
            )
        );
    }

    // ── Segments ──────────────────────────────────────────────────────────

    /**
     * `GET /crm/segments`.
     */
    public function segments(Request $request): JsonResponse
    {
        $items = $this->segments->listSegments(
            (int) $request->query('limit', 50),
            (int) $request->query('offset', 0)
        );

        return response()->json(
            array(
                'success' => true,
                'data' => array(
                    'items' => $items,
                    'total' => count($items),
                ),
            )
        );
    }

    /**
     * `GET /crm/segments/{id}`.
     */
    public function segment(string $id): JsonResponse
    {
        $segment = $this->segments->getSegment($id);

        if (null === $segment) {
            return $this->notFound('Segment not found.');
        }

        return response()->json(
            array(
                'success' => true,
                'data' => array('segment' => $segment),
            )
        );
    }

    /**
     * `POST /crm/segments`.
     */
    public function saveSegment(Request $request): JsonResponse
    {
        $rule = $request->input('rule');

        if (! is_array($rule)) {
            $rule = array(
                'match' => (string) $request->input('match', 'all'),
                'groups' => $request->input('groups', array()),
            );
        }

        try {
            $parsed = SegmentRule::fromArray($rule);
        } catch (InvalidArgumentException $exception) {
            return $this->invalid('invalid_rule', $exception->getMessage());
        }

        if (array() === $parsed->groups) {
            return $this->invalid('empty_rule', 'A segment needs at least one condition group.');
        }

        $segment = $this->segments->saveSegment(
            array(
                'id' => (string) $request->input('id', ''),
                'name' => (string) $request->input('name', ''),
                'description' => (string) $request->input('description', ''),
                'status' => (string) $request->input('status', 'active'),
                'rule' => $parsed->toArray(),
            )
        );

        if (null === $segment) {
            return $this->invalid('segment_not_saved', 'The segment could not be saved.');
        }

        return response()->json(
            array(
                'success' => true,
                'data' => array('segment' => $segment),
            )
        );
    }

    /**
     * `GET /crm/segments/{id}/preview`.
     */
    	public function previewSegment(Request $request, string $id): JsonResponse
    	{
    		// The console's preview card renders `segment_id`, `rule_hash` and
    		// `taken_at` beside the count, so the response is the frozen snapshot
    		// shape the WordPress endpoint serves — not the bare evaluator preview.
    		$snapshot = $this->segments->snapshotSegment(
    			$id,
    			(int) $request->query('limit', 10),
    			(int) $request->query('max_scan', 2000)
    		);

    		if (null === $snapshot) {
    			return $this->notFound('Segment not found.');
    		}

    		return response()->json(
    			array(
    				'success' => true,
    				'data' => $snapshot->toArray(),
    			)
    		);
    	}

    // ── Campaigns ─────────────────────────────────────────────────────────

    /**
     * `GET /crm/campaigns`.
     */
    public function campaigns(Request $request): JsonResponse
    {
        $items = $this->campaigns->listCampaigns(
            (int) $request->query('limit', 50),
            (int) $request->query('offset', 0)
        );

        return response()->json(
            array(
                'success' => true,
                'data' => array(
                    'items' => $items,
                    'total' => count($items),
                ),
            )
        );
    }

    /**
     * `GET /crm/campaigns/capabilities`.
     *
     * Scheduling is honest about the split: the records and results live here,
     * the send path lives on the WordPress fleet until a channel transport is
     * bound to this runtime. The console disables the run action rather than
     * offering one that cannot work.
     */
    public function campaignCapabilities(): JsonResponse
    {
        return response()->json(
            array(
                'runner' => false,
                'scheduling' => false,
                'reason' => 'Campaign records and results are served here; sending needs a channel transport, which this runtime does not bind yet.',
            )
        );
    }

    /**
     * `GET /crm/campaigns/{id}`.
     */
    public function campaign(string $id): JsonResponse
    {
        $campaign = $this->campaigns->getCampaign($id);

        if (null === $campaign) {
            return $this->notFound('Campaign not found.');
        }

        return response()->json(
            array(
                'success' => true,
                'data' => array('campaign' => $campaign),
            )
        );
    }

    /**
     * `POST /crm/campaigns`.
     */
    public function saveCampaign(Request $request): JsonResponse
    {
        $name = trim((string) $request->input('name', ''));

        if ('' === $name) {
            return $this->invalid('invalid_campaign', 'A campaign needs a name.');
        }

        $segmentId = trim((string) $request->input('segment_id', ''));

        if ('' !== $segmentId && null === $this->segments->getSegment($segmentId)) {
            return $this->invalid('segment_not_found', sprintf('No segment with the id "%s" exists.', $segmentId));
        }

        $channels = array_values(
            array_intersect(
                array_map('strval', (array) $request->input('channels', array())),
                Campaign::CHANNELS
            )
        );

        if (array() === $channels) {
            return $this->invalid('campaign_no_channels', 'A campaign needs at least one supported channel.');
        }

        $campaign = $this->campaigns->saveCampaign(
            array(
                'id' => (string) $request->input('id', ''),
                'name' => $name,
                'segment_id' => $segmentId,
                'channels' => $channels,
                'subject' => (string) $request->input('subject', ''),
                'body' => (string) $request->input('body', ''),
                'scheduled_at' => (string) $request->input('scheduled_at', ''),
                'owner_id' => $this->userId($request),
            )
        );

        if (null === $campaign) {
            return $this->invalid('campaign_not_saved', 'The campaign could not be saved.');
        }

        return response()->json(
            array(
                'success' => true,
                'data' => array('campaign' => $campaign),
            )
        );
    }

    /**
     * `POST /crm/campaigns/{id}/transition`.
     */
    public function transitionCampaign(Request $request, string $id): JsonResponse
    {
        $to = trim((string) $request->input('to', ''));

        if ('' === $to) {
            return $this->invalid('invalid_transition', 'A target state is required.');
        }

        try {
            $campaign = $this->campaigns->transitionCampaign($id, $to);
        } catch (InvalidArgumentException $exception) {
            return $this->invalid('invalid_transition', $exception->getMessage());
        }

        if (null === $campaign) {
            return $this->notFound('Campaign not found.');
        }

        return response()->json(
            array(
                'success' => true,
                'data' => array('campaign' => $campaign),
            )
        );
    }

    /**
     * `GET /crm/campaigns/{id}/performance`.
     */
    public function campaignPerformance(Request $request, string $id): JsonResponse
    {
        $campaign = $this->campaigns->getCampaign($id);

        if (null === $campaign) {
            return $this->notFound('Campaign not found.');
        }

        $includeSnapshot = (bool) $request->query('include_snapshot', false);
        $snapshot = $includeSnapshot ? $this->campaigns->snapshotOf($id) : null;

        return response()->json(
            array(
                'success' => true,
                'data' => array(
                    'campaign' => $campaign,
                    'performance' => $this->campaigns->performance($id),
                    'snapshot' => null === $snapshot ? null : $snapshot->toArray(),
                ),
            )
        );
    }

    	// ── Helpers ───────────────────────────────────────────────────────────

    	/**
    	 * Campaign attention counts.
    	 *
    	 * The state machine has no approval state, so "ready to run" is draft,
    	 * scheduled and paused plus the per-campaign failed-send totals.
    	 *
    	 * @return array<string, mixed>
    	 */
    	private function campaignMetrics(): array
    	{
    		$items = $this->campaigns->listCampaigns(200, 0);

    		$counts = array_fill_keys(array('draft', 'scheduled', 'running', 'paused', 'completed', 'cancelled'), 0);
    		$failed = 0;
    		$attention = array();

    		foreach ($items as $campaign) {
    			$status = (string) ($campaign['status'] ?? 'draft');
    			$status = '' === $status ? 'draft' : $status;

    			if (isset($counts[$status])) {
    				++$counts[$status];
    			}

    			$counters = is_array($campaign['counters'] ?? null) ? $campaign['counters'] : array();
    			$campaignFailed = (int) ($counters['failed'] ?? 0);

    			$failed += $campaignFailed;

    			if ($campaignFailed > 0) {
    				$attention[] = array(
    					'id' => (string) ($campaign['id'] ?? ''),
    					'name' => (string) ($campaign['name'] ?? ''),
    					'status' => $status,
    					'failed' => $campaignFailed,
    				);
    			}
    		}

    		usort(
    			$attention,
    			static function (array $a, array $b): int {
    				return $b['failed'] <=> $a['failed'];
    			}
    		);

    		return array(
    			'draft' => $counts['draft'],
    			'scheduled' => $counts['scheduled'],
    			'running' => $counts['running'],
    			'paused' => $counts['paused'],
    			'completed' => $counts['completed'],
    			'cancelled' => $counts['cancelled'],
    			'failed_sends' => $failed,
    			'attention' => array_slice($attention, 0, 5),
    			'attention_count' => count($attention),
    		);
    	}

    /**
     * Shared list arguments.
     *
     * @return array<string, mixed>
     */
    private function listArgs(Request $request): array
    {
        return array(
            'search' => (string) $request->query('search', ''),
            'page' => (int) $request->query('page', 1),
            'per_page' => (int) $request->query('per_page', 25),
            'orderby' => (string) $request->query('orderby', 'date'),
            'order' => (string) $request->query('order', 'desc'),
        );
    }

    /**
     * A comma-separated (or repeated) query argument as a list.
     *
     * @param mixed $value Raw value.
     * @return list<string>
     */
    private function csv(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (! is_array($value)) {
            return array();
        }

        $items = array();

        foreach ($value as $item) {
            if (is_scalar($item) && '' !== trim((string) $item)) {
                $items[] = trim((string) $item);
            }
        }

        return $items;
    }

    /**
     * Acting user id (0 for a machine principal).
     */
    private function userId(Request $request): int
    {
        $user = $request->user();

        return null === $user ? 0 : (int) $user->getAuthIdentifier();
    }

    /**
     * 404 envelope.
     */
    private function notFound(string $message): JsonResponse
    {
        return response()->json(
            array(
                'success' => false,
                'code' => 'not_found',
                'message' => $message,
            ),
            404
        );
    }

    /**
     * 422 envelope.
     */
    private function invalid(string $code, string $message): JsonResponse
    {
        return response()->json(
            array(
                'success' => false,
                'ok' => false,
                'code' => $code,
                'message' => $message,
                'error' => array(
                    'code' => $code,
                    'message' => $message,
                ),
            ),
            422
        );
    }
}
