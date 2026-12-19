<?php
/**
 * oOS Laravel configuration.
 *
 * Publish this file with: php artisan vendor:publish --tag=oos-config
 * Environment variables with the NVOOS_ prefix override these values.
 */

return array(

	/*
	|--------------------------------------------------------------------------
	| Pro entitlement (Proposal 090-B ADR-7 · Proposal 149 T-0.8)
	|--------------------------------------------------------------------------
	|
	| Which Pro surfaces this installation is entitled to. Three driver
	| families share one contract (`ProEntitlementInterface`):
	|
	|   allow  — every feature entitled. Development, CI, and a private
	|            deployment enforced elsewhere.
	|   deny   — nothing entitled. Base-only and fail-closed deployments.
	|   config — only the features listed in `features`.
	|   license— resolve against the commercial licence server.
	|
	| Unknown drivers fail closed. `features` is applied last and wins in both
	| directions, so an operator can grant or revoke a single surface without
	| touching the licence server.
	|
	| Tenancy note: this block is the INSTALL-LEVEL default. A host that owns
	| per-estate licences (the Laravel admin resolves each tenant's key) binds
	| its own decorator over this contract; these values remain the fallback
	| for an estate with no licence of its own.
	|
	| Before Proposal 149 T-0.8 these settings had no home in the shipped
	| config file at all — `config('oos.pro_entitlement')` was always empty, so
	| the runtime was permanently on the `allow` default and could not be
	| configured without publishing the file by hand.
	|
	*/
	'pro_entitlement' => array(
		'driver' => env( 'NVOOS_PRO_ENTITLEMENT_DRIVER', 'allow' ),

		// Licence-server driver.
		'license_key' => env( 'NVOOS_PRO_LICENSE_KEY', '' ),
		'server_url' => env( 'NVOOS_PRO_LICENSE_SERVER', '' ),
		'instance_id' => env( 'NVOOS_PRO_LICENSE_INSTANCE', '' ),
		'product' => env( 'NVOOS_PRO_LICENSE_PRODUCT', 'mcp-ai-wpoos-pro' ),

		// `config` driver plan label (diagnostics only; `features` decides).
		'plan' => env( 'NVOOS_PRO_PLAN', 'compliance' ),

		// Operator overrides: feature => bool.
		'features' => array(),

		// Licence cache windows (seconds).
		'ttl' => (int) env( 'NVOOS_PRO_ENTITLEMENT_TTL', 43200 ),
		'denied_ttl' => (int) env( 'NVOOS_PRO_ENTITLEMENT_DENIED_TTL', 300 ),
		'grace_ttl' => (int) env( 'NVOOS_PRO_ENTITLEMENT_GRACE_TTL', 604800 ),
		'timeout' => (int) env( 'NVOOS_PRO_ENTITLEMENT_TIMEOUT', 10 ),
	),

	/*
	|--------------------------------------------------------------------------
	| Media worker
	|--------------------------------------------------------------------------
	|
	| The media worker is the same sidecar the WordPress plugin uses
	| (`addons/media-worker`): `GET /api/health`, `POST /api/image/optimize`.
	| Reusing it means the Laravel runtime gets Sharp-based processing without
	| a PHP image pipeline of its own.
	|
	| `url` empty means the media command centre is reported unavailable —
	| the console hides Media Ops rather than opening a dead page.
	|
	| `token` is sent as `X-Site-Token`; the worker accepts it in single-tenant
	| mode (`WORKER_API_TOKEN`) or maps it to a site in multi-tenant mode
	| (`SITE_TOKENS`). An empty token is only valid against a lenient
	| development worker.
	|
	*/
	'media_worker' => array(
		'url'     => env( 'NVOOS_MEDIA_WORKER_URL', '' ),
		'token'   => env( 'NVOOS_MEDIA_WORKER_TOKEN', '' ),
		'timeout' => (int) env( 'NVOOS_MEDIA_WORKER_TIMEOUT', 3 ),
		// Per-image optimisation is a real Sharp pipeline, not a probe.
		'optimize_timeout' => (int) env( 'NVOOS_MEDIA_WORKER_OPTIMIZE_TIMEOUT', 60 ),
		// Composition sends two images to a model provider, which is slower than
		// any Sharp pipeline; it is allowed longer than the edit default.
		'compose_timeout' => (int) env( 'NVOOS_MEDIA_WORKER_COMPOSE_TIMEOUT', 180 ),
		// A generation may download a provider-hosted image after the model
		// answers (OpenAI returns a URL), so the budget covers both hops.
		'generate_timeout' => (int) env( 'NVOOS_MEDIA_WORKER_GENERATE_TIMEOUT', 180 ),
		// Video is two operations: submission is one quick HTTP call because the
		// adapter sends wait false, and each poll is another.
		'video_submit_timeout' => (int) env( 'NVOOS_MEDIA_WORKER_VIDEO_SUBMIT_TIMEOUT', 120 ),
		'video_status_timeout' => (int) env( 'NVOOS_MEDIA_WORKER_VIDEO_STATUS_TIMEOUT', 30 ),
		// Cron expression for the nightly sweep; empty disables it. The
		// schedule is registered in `bootstrap/app.php` only when this is a
		// valid expression, so an empty value schedules nothing.
		'sweep_schedule' => env( 'NVOOS_MEDIA_SWEEP_SCHEDULE', '' ),
	),

	/*
	|--------------------------------------------------------------------------
	| Knowledge router (Proposal 198, Epic 6)
	|--------------------------------------------------------------------------
	|
	| Optional overrides for the hybrid knowledge router's source weights,
	| keyed `okf`, `vector`, `paper`. Leave empty to use the router's
	| feature-derived defaults. Unknown keys and non-positive values are
	| ignored, and the surviving weights are normalised to 1.0 before fusion.
	| Weights shape fused results; they never reorder the routing plan.
	|
	*/
	'okf' => array(
		'router_weights' => array(),
	),

	/*
	|--------------------------------------------------------------------------
	| Content Model
	|--------------------------------------------------------------------------
	|
	| The Eloquent model that oOS tools use when reading and writing content.
	| Set this to your application's content model (e.g., App\Models\Post).
	| The model must have at minimum: id, title, content, status, type,
	| author_id, created_at, updated_at columns.
	|
	*/
	'content_model' => env( 'NVOOS_CONTENT_MODEL', \Nvoos\Laravel\Models\NvoosPost::class ),

	/*
	|--------------------------------------------------------------------------
	| Content schema
	|--------------------------------------------------------------------------
	|
	| Declarative equivalent of WordPress's register_post_type() and
	| register_taxonomy(). SchemaStoreInterface reads these keys so core tools
	| can introspect the content model the same way on both runtimes.
	|
	| The shape deliberately mirrors WordPress's post type arguments, and the
	| `supports` list mirrors post_type_supports(), so a ported tool cannot tell
	| which runtime answered.
	|
	*/
	'content_types'    => array(
		'post' => array(
			'label'        => 'Posts',
			'description'  => 'Default blog content type.',
			'public'       => true,
			'hierarchical' => false,
			'has_archive'  => true,
			'show_in_rest' => true,
			'rest_base'    => 'posts',
			'labels'       => array(
				'name'          => 'Posts',
				'singular_name' => 'Post',
				'add_new_item'  => 'Add New Post',
				'edit_item'     => 'Edit Post',
				'view_item'     => 'View Post',
				'search_items'  => 'Search Posts',
				'not_found'     => 'No posts found.',
				'all_items'     => 'All Posts',
			),
			'capabilities' => array(
				'edit_post'     => 'edit_post',
				'read_post'     => 'read_post',
				'delete_post'   => 'delete_post',
				'edit_posts'    => 'edit_posts',
				'publish_posts' => 'publish_posts',
			),
			'supports'     => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'comments', 'revisions', 'custom-fields' ),
			'statuses'     => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'meta_fields'  => array(),
		),
		'page' => array(
			'label'        => 'Pages',
			'description'  => 'Hierarchical static content.',
			'public'       => true,
			'hierarchical' => true,
			'has_archive'  => false,
			'show_in_rest' => true,
			'rest_base'    => 'pages',
			'labels'       => array(
				'name'          => 'Pages',
				'singular_name' => 'Page',
				'add_new_item'  => 'Add New Page',
				'edit_item'     => 'Edit Page',
				'view_item'     => 'View Page',
				'search_items'  => 'Search Pages',
				'not_found'     => 'No pages found.',
				'all_items'     => 'All Pages',
			),
			'capabilities' => array(
				'edit_page'     => 'edit_page',
				'read_page'     => 'read_page',
				'delete_page'   => 'delete_page',
				'edit_pages'    => 'edit_pages',
				'publish_pages' => 'publish_pages',
			),
			'supports'     => array( 'title', 'editor', 'author', 'thumbnail', 'page-attributes', 'custom-fields', 'revisions' ),
			'statuses'     => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'meta_fields'  => array(),
		),
		/*
		 * Project management family (090-e §7 #1). Mirrors the WordPress
		 * mcp_ai_task / mcp_ai_project CPTs: same slugs, labels, supports and
		 * meta keys, so list_tasks / list_projects return the same rows and
		 * fields on both runtimes.
		 */
		'mcp_ai_task'    => array(
			'label'        => 'Tasks',
			'description'  => 'Project management tasks.',
			'public'       => false,
			'hierarchical' => false,
			'has_archive'  => false,
			'show_in_rest' => true,
			'rest_base'    => 'tasks',
			'labels'       => array(
				'name'          => 'Tasks',
				'singular_name' => 'Task',
				'add_new_item'  => 'Add New Task',
				'edit_item'     => 'Edit Task',
				'view_item'     => 'View Task',
				'search_items'  => 'Search Tasks',
				'not_found'     => 'No tasks found.',
				'all_items'     => 'All Tasks',
			),
			'capabilities' => array(
				'edit_post'     => 'edit_post',
				'read_post'     => 'read_post',
				'delete_post'   => 'delete_post',
				'edit_posts'    => 'edit_posts',
				'publish_posts' => 'publish_posts',
			),
			'supports'     => array( 'title', 'editor', 'author' ),
			'statuses'     => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'meta_fields'  => array(
				'_task_status'           => array(
					'label' => 'Task Status',
					'type'  => 'string',
					'enum'  => array( 'todo', 'in-progress', 'review', 'completed', 'cancelled' ),
				),
				'_task_priority'         => array(
					'label' => 'Priority',
					'type'  => 'string',
					'enum'  => array( 'low', 'medium', 'high', 'urgent' ),
				),
				'_task_category'         => array(
					'label' => 'Category',
					'type'  => 'string',
					'enum'  => array( 'general', 'bug', 'feature', 'maintenance', 'research', 'documentation', 'design', 'testing' ),
				),
				'_task_project_id'       => array(
					'label' => 'Project ID',
					'type'  => 'integer',
				),
				'_task_due_date'         => array(
					'label'  => 'Due Date',
					'type'   => 'string',
					'format' => 'date',
				),
				'_task_assigned_to'      => array(
					'label' => 'Assigned To',
					'type'  => 'integer',
				),
				'_task_tags'             => array(
					'label' => 'Tags',
					'type'  => 'string',
				),
				'_task_estimated_effort' => array(
					'label' => 'Estimated Effort (hours)',
					'type'  => 'number',
				),
				'_task_actual_effort'    => array(
					'label' => 'Actual Effort (hours)',
					'type'  => 'number',
				),
				'_task_depends_on'       => array(
					'label' => 'Depends On',
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
				'_task_blocks'           => array(
					'label' => 'Blocks',
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
			),
		),
		'mcp_ai_project' => array(
			'label'        => 'Projects',
			'description'  => 'Project management projects.',
			'public'       => false,
			'hierarchical' => false,
			'has_archive'  => false,
			'show_in_rest' => true,
			'rest_base'    => 'projects',
			'labels'       => array(
				'name'          => 'Projects',
				'singular_name' => 'Project',
				'add_new_item'  => 'Add New Project',
				'edit_item'     => 'Edit Project',
				'view_item'     => 'View Project',
				'search_items'  => 'Search Projects',
				'not_found'     => 'No projects found.',
				'all_items'     => 'All Projects',
			),
			'capabilities' => array(
				'edit_post'     => 'edit_post',
				'read_post'     => 'read_post',
				'delete_post'   => 'delete_post',
				'edit_posts'    => 'edit_posts',
				'publish_posts' => 'publish_posts',
			),
			'supports'     => array( 'title', 'editor', 'author', 'thumbnail' ),
			'statuses'     => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'meta_fields'  => array(
				'_project_status'      => array(
					'label' => 'Project Status',
					'type'  => 'string',
					'enum'  => array( 'planning', 'active', 'on-hold', 'completed', 'cancelled' ),
				),
				'_project_start_date'  => array(
					'label'  => 'Start Date',
					'type'   => 'string',
					'format' => 'date',
				),
				'_project_end_date'    => array(
					'label'  => 'End Date',
					'type'   => 'string',
					'format' => 'date',
				),
				'_project_assigned_to' => array(
					'label'       => 'Assigned To',
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					// String IDs keep membership matching portable: the filter
					// is LIKE '%"<id>"%', which matches a JSON array element
					// and a PHP-serialized string element alike.
					'description' => 'Array of user IDs stored as strings.',
				),
			),
		),
		/*
		 * Multi-agent teams (090-g Phase 4 parity). Mirrors the WordPress
		 * mcp_ai_team CPT and the meta keys its REST controller reads, so the
		 * shared console TeamsPage gets the same contract on both runtimes.
		 * Members are profession catalogue slugs rather than post IDs: the
		 * catalogue is reference data here.
		 */
		'mcp_ai_team'    => array(
			'label'        => 'Teams',
			'description'  => 'Multi-agent teams composed of profession members.',
			'public'       => false,
			'hierarchical' => false,
			'has_archive'  => false,
			'show_in_rest' => true,
			'rest_base'    => 'teams',
			'labels'       => array(
				'name'          => 'Teams',
				'singular_name' => 'Team',
				'add_new_item'  => 'Add New Team',
				'edit_item'     => 'Edit Team',
				'view_item'     => 'View Team',
				'search_items'  => 'Search Teams',
				'not_found'     => 'No teams found.',
				'all_items'     => 'All Teams',
			),
			'capabilities' => array(
				'edit_post'     => 'edit_post',
				'read_post'     => 'read_post',
				'delete_post'   => 'delete_post',
				'edit_posts'    => 'edit_posts',
				'publish_posts' => 'publish_posts',
			),
			'supports'     => array( 'title', 'editor', 'author', 'thumbnail' ),
			'statuses'     => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'meta_fields'  => array(
				'_wp_mcp_ai_team_members'             => array(
					'label'       => 'Profession Members',
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => 'Array of profession catalogue slugs.',
				),
				'_wp_mcp_ai_team_orchestration_mode'  => array(
					'label' => 'Orchestration Mode',
					'type'  => 'string',
				),
				'_wp_mcp_ai_team_result_aggregation'  => array(
					'label' => 'Result Aggregation',
					'type'  => 'string',
				),
				'_wp_mcp_ai_team_driver_assistant'    => array(
					'label' => 'Driver Assistant',
					'type'  => 'integer',
				),
			),
		),
		/*
		 * Classroom family (090-d cluster 3), local-mirror scope: the content
		 * types the ECA tools read, without the Google Classroom sync that
		 * populates them on WordPress. Google/ISAMS-backed fields are mirrored
		 * as strings so rows keep their shape and stay empty on this runtime.
		 */
		'mcp_ai_eca'     => array(
			'label'        => 'ECAs',
			'description'  => 'Extra-curricular activities (courses).',
			'public'       => false,
			'hierarchical' => false,
			'has_archive'  => false,
			'show_in_rest' => true,
			'rest_base'    => 'ecas',
			'labels'       => array(
				'name'          => 'ECAs',
				'singular_name' => 'ECA',
				'add_new_item'  => 'Add New ECA',
				'edit_item'     => 'Edit ECA',
				'view_item'     => 'View ECA',
				'search_items'  => 'Search ECAs',
				'not_found'     => 'No ECAs found.',
				'all_items'     => 'All ECAs',
			),
			'capabilities' => array(
				'edit_post'     => 'edit_post',
				'read_post'     => 'read_post',
				'delete_post'   => 'delete_post',
				'edit_posts'    => 'edit_posts',
				'publish_posts' => 'publish_posts',
			),
			'supports'     => array( 'title', 'editor', 'author', 'thumbnail' ),
			'statuses'     => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'meta_fields'  => array(
				'_eca_status'               => array(
					'label' => 'Status',
					'type'  => 'string',
				),
				'_eca_type'                 => array(
					'label' => 'Type',
					'type'  => 'string',
				),
				'_eca_code'                 => array(
					'label' => 'Code',
					'type'  => 'string',
				),
				'_eca_venue'                => array(
					'label' => 'Venue',
					'type'  => 'string',
				),
				'_eca_day'                  => array(
					'label' => 'Day',
					'type'  => 'string',
				),
				'_eca_start_time'           => array(
					'label' => 'Start Time',
					'type'  => 'string',
				),
				'_eca_end_time'             => array(
					'label' => 'End Time',
					'type'  => 'string',
				),
				'_eca_booking_type'         => array(
					'label' => 'Booking Type',
					'type'  => 'string',
				),
				'_eca_cost'                 => array(
					'label' => 'Cost',
					'type'  => 'number',
				),
				'_eca_cost_period'          => array(
					'label' => 'Cost Period',
					'type'  => 'string',
				),
				'_eca_is_paid'              => array(
					'label' => 'Paid',
					// WordPress stores the checkbox encoding, not a boolean
					// (`get_post_meta(...) === 'yes'` in the ECA tools).
					'type'  => 'string',
					'enum'  => array( 'yes', 'no' ),
				),
				'_eca_requires_audition'    => array(
					'label' => 'Requires Audition',
					'type'  => 'string',
					'enum'  => array( 'yes', 'no' ),
				),
				'_eca_max_students'         => array(
					'label' => 'Maximum Students',
					'type'  => 'integer',
				),
				'_eca_current_enrollment'   => array(
					'label' => 'Current Enrolment',
					'type'  => 'integer',
				),
				'_eca_teachers'             => array(
					'label' => 'Teachers',
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
				'_eca_year_groups'          => array(
					'label' => 'Year Groups',
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'_eca_student_enrollments'  => array(
					'label'                => 'Student Enrolments',
					// Id-keyed map of enrolment records, not a list of ids:
					// every consumer reads `$enrolments[ $student_id ]`.
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'       => 'object',
						'properties' => array(
							'enrollment_type' => array( 'type' => 'string' ),
							'enrollment_date' => array( 'type' => 'string' ),
							'payment_status'  => array( 'type' => 'string' ),
							'amount_due'      => array( 'type' => 'number' ),
							'notes'           => array( 'type' => 'string' ),
							'enrolled_by'     => array( 'type' => 'integer' ),
						),
					),
				),
				// Per-enrolment records. Nothing in the ECA family writes this
				// key — enrolment tools maintain `_eca_student_enrollments` —
				// but the WordPress detail tool reads it and a synced site may
				// have it populated, so the port accepts it too.
				'_eca_enrollments'          => array(
					'label' => 'Enrolment Records',
					'type'  => 'array',
				),
				'_eca_currency'             => array(
					'label' => 'Currency',
					'type'  => 'string',
				),
				'_eca_term'                 => array(
					'label' => 'Term',
					'type'  => 'string',
				),
				'_eca_sessions'             => array(
					'label' => 'Sessions',
					'type'  => 'array',
				),
				'_eca_attendance_log'       => array(
					'label'                => 'Attendance Log',
					// Date-keyed map of session records: `[ '2026-11-14' => … ]`.
					// Distinct from the enrolment maps, which are id-keyed.
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'       => 'object',
						'properties' => array(
							'date'          => array( 'type' => 'string' ),
							'recorded_by'   => array( 'type' => 'integer' ),
							'recorded_at'   => array( 'type' => 'string' ),
							'session_notes' => array( 'type' => 'string' ),
							'attendees'     => array( 'type' => 'array' ),
							'present_count' => array( 'type' => 'integer' ),
							'absent_count'  => array( 'type' => 'integer' ),
							'late_count'    => array( 'type' => 'integer' ),
							'excused_count' => array( 'type' => 'integer' ),
						),
					),
				),
				'_eca_change_history'       => array(
					'label' => 'Change History',
					// Plain list of audit records (withdrawals today), appended to.
					'type'  => 'array',
				),
				// Populated by the WordPress-only Google Classroom sync.
				'_eca_google_course_id'     => array(
					'label' => 'Google Course ID',
					'type'  => 'string',
				),
				'_eca_classroom_sync'       => array(
					'label' => 'Classroom Sync State',
					'type'  => 'string',
				),
				'_eca_isams_sync_id'        => array(
					'label' => 'ISAMS Sync ID',
					'type'  => 'string',
				),
			),
		),
		'mcp_ai_student' => array(
			'label'        => 'Students',
			'description'  => 'Students enrolled in extra-curricular activities.',
			'public'       => false,
			'hierarchical' => false,
			'has_archive'  => false,
			'show_in_rest' => true,
			'rest_base'    => 'students',
			'labels'       => array(
				'name'          => 'Students',
				'singular_name' => 'Student',
				'add_new_item'  => 'Add New Student',
				'edit_item'     => 'Edit Student',
				'view_item'     => 'View Student',
				'search_items'  => 'Search Students',
				'not_found'     => 'No students found.',
				'all_items'     => 'All Students',
			),
			'capabilities' => array(
				'edit_post'     => 'edit_post',
				'read_post'     => 'read_post',
				'delete_post'   => 'delete_post',
				'edit_posts'    => 'edit_posts',
				'publish_posts' => 'publish_posts',
			),
			'supports'     => array( 'title', 'editor', 'author', 'thumbnail' ),
			'statuses'     => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'meta_fields'  => array(
				'_student_first_name'     => array(
					'label' => 'First Name',
					'type'  => 'string',
				),
				'_student_last_name'      => array(
					'label' => 'Last Name',
					'type'  => 'string',
				),
				'_student_email'          => array(
					'label' => 'Email',
					'type'  => 'string',
				),
				'_student_year_group'     => array(
					'label' => 'Year Group',
					'type'  => 'string',
				),
				'_student_house'          => array(
					'label' => 'House',
					'type'  => 'string',
				),
				'_student_eca_enrollments' => array(
					'label'                => 'ECA Enrolments',
					// Id-keyed map of enrolment records, mirroring
					// `_eca_student_enrollments` on the activity side.
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'       => 'object',
						'properties' => array(
							'enrollment_type' => array( 'type' => 'string' ),
							'enrollment_date' => array( 'type' => 'string' ),
							'payment_status'  => array( 'type' => 'string' ),
							'amount_due'      => array( 'type' => 'number' ),
							'notes'           => array( 'type' => 'string' ),
							'enrolled_by'     => array( 'type' => 'integer' ),
						),
					),
				),
				// Populated by the WordPress-only Classroom / ISAMS sync.
				'_student_google_id'      => array(
					'label' => 'Google User ID',
					'type'  => 'string',
				),
				'_student_isams_id'       => array(
					'label' => 'ISAMS ID',
					'type'  => 'string',
				),
				'_student_isams_synced'   => array(
					'label' => 'ISAMS Synced',
					'type'  => 'string',
					'enum'  => array( 'yes', 'no' ),
				),
			),
		),
	),

	'content_statuses' => array(
		'publish' => 'Published',
		'future'  => 'Scheduled',
		'draft'   => 'Draft',
		'pending' => 'Pending Review',
		'private' => 'Private',
	),

	'taxonomies'       => array(
		'category' => array(
			'label'        => 'Categories',
			'hierarchical' => true,
			'public'       => true,
			'description'  => '',
			'post_types'   => array( 'post' ),
		),
		'post_tag' => array(
			'label'        => 'Tags',
			'hierarchical' => false,
			'public'       => true,
			'description'  => '',
			'post_types'   => array( 'post' ),
		),
		'mcp_ai_eca_category' => array(
			'label'        => 'ECA Categories',
			'hierarchical' => true,
			'public'       => true,
			'description'  => 'Categories used to group extra-curricular activities.',
			'post_types'   => array( 'mcp_ai_eca' ),
		),
	),

	/*
	|--------------------------------------------------------------------------
	| Profession catalogue
	|--------------------------------------------------------------------------
	|
	| Professions are reference data: code-owned, versioned and read-only.
	| Point this at a licensed catalogue directory containing JSON documents
	| with a `professions` array — the same shape the WordPress plugin seeds
	| its profession CPT from. The shipped starter catalogue is MIT-licensed;
	| a deployment can point NVOOS_PROFESSIONS_PATH at a fuller one.
	|
	*/
	'professions'      => array(
		'path' => env( 'NVOOS_PROFESSIONS_PATH', __DIR__ . '/../resources/professions' ),

		/*
		| Catalogue reads are cached under a key that embeds the manifest's
		| `catalogue_version`. Bumping the version invalidates every entry without
		| a purge; entries from the previous generation expire on their own TTL.
		| Set to 0 to disable caching (every read goes to disk).
		*/
		'cache_ttl' => (int) env( 'NVOOS_PROFESSIONS_CACHE_TTL', 86400 ),
	),

	/*
	|--------------------------------------------------------------------------
	| Skill catalogue
	|--------------------------------------------------------------------------
	|
	| Installed Agent Skills: one directory per skill, each holding a SKILL.md
	| whose YAML frontmatter declares `name` and `description`, optionally
	| `license` and `compatibility`. The console's assistant editor lists this
	| catalogue to populate its skill picker.
	|
	| A missing directory is an empty catalogue, not an error — a fresh install
	| has no skills. Installing or editing a skill is not available on this
	| runtime yet (the WordPress side ships a full manager).
	|
	*/
	'skills'           => array(
		'path' => env( 'NVOOS_SKILLS_PATH', storage_path( 'app/skills' ) ),
	),

	/*
	|--------------------------------------------------------------------------
	| OKF knowledge bundles
	|--------------------------------------------------------------------------
	|
	| One directory per bundle, each containing Markdown concepts with YAML
	| frontmatter (the OKF format). The console's chat drawer browses and
	| searches these through `GET /api/v1/okf/*`.
	|
	| WordPress keeps bundles in `uploads/mcp-ai-wpoos/knowledge`; this runtime
	| reads its own storage. A missing root is an empty bundle list, not an
	| error.
	|
	*/
	'okf'              => array(
		'path' => env( 'NVOOS_OKF_PATH', storage_path( 'app/knowledge' ) ),
	),

	/*
	|--------------------------------------------------------------------------
	| AI Provider API Keys
	|--------------------------------------------------------------------------
	|
	| API keys for each AI provider. Prefer the standard Laravel services
	| config (services.openai.key) which is picked up automatically.
	| These values are fallbacks used when services config is absent.
	|
	*/
	'api_keys' => array(
		'openai'       => env( 'OPENAI_API_KEY' ),
		'gemini'       => env( 'GEMINI_API_KEY' ),
		'anthropic'    => env( 'ANTHROPIC_API_KEY' ),
		'deepseek'     => env( 'DEEPSEEK_API_KEY' ),
		'openrouter'   => env( 'OPENROUTER_API_KEY' ),
		'nvcloud'      => env( 'NVCLOUD_API_KEY' ),
		'kimi'         => env( 'KIMI_API_KEY' ),
		'digitalocean' => env( 'DIGITALOCEAN_API_KEY' ),
		'nvidia_nim'   => env( 'NVIDIA_NIM_API_KEY' ),
		'cloudflare'   => env( 'CLOUDFLARE_API_KEY' ),
	),

	/*
	|--------------------------------------------------------------------------
	| Default Provider & Model
	|--------------------------------------------------------------------------
	|
	| The provider and model used when none is specified per-request.
	| Override via environment: NVOOS_DEFAULT_PROVIDER, NVOOS_DEFAULT_MODEL.
	|
	*/
	'default_provider'     => env( 'NVOOS_DEFAULT_PROVIDER', 'openai' ),
	'default_model'        => env( 'NVOOS_DEFAULT_MODEL', 'gpt-4o-mini' ),
	'default_gemini_model' => env( 'NVOOS_DEFAULT_GEMINI_MODEL', 'gemini-2.0-flash' ),

	/*
	|--------------------------------------------------------------------------
	| HTTP Request Configuration
	|--------------------------------------------------------------------------
	|
	| Timeout and retry settings for calls to AI provider APIs.
	|
	*/
	'request_timeout' => (int) env( 'NVOOS_REQUEST_TIMEOUT', 60 ),

	/*
	|--------------------------------------------------------------------------
	| Rate Limiting
	|--------------------------------------------------------------------------
	*/
	'enable_rate_limiting' => (bool) env( 'NVOOS_ENABLE_RATE_LIMITING', false ),
	'rate_limit_requests'  => (int) env( 'NVOOS_RATE_LIMIT_REQUESTS', 100 ),
	'rate_limit_window'    => (int) env( 'NVOOS_RATE_LIMIT_WINDOW', 3600 ),

	/*
	|--------------------------------------------------------------------------
	| Console rate limit
	|--------------------------------------------------------------------------
	|
	| The console issues many small reads per page. Tool execution keeps its
	| own tighter limiter (`throttle:tools`); this budget covers admin CRUD.
	|
	*/
	'console_rate_limit'   => (int) env( 'NVOOS_CONSOLE_RATE_LIMIT', 600 ),

	/*
	|--------------------------------------------------------------------------
	| Contract and schema versions
	|--------------------------------------------------------------------------
	|
	| `contract_version` is the HTTP contract the console speaks; it asserts
	| `mcp-ai/v1` + version 1 on boot and refuses to run against anything else.
	| `schema_version` is written into `nvoos_meta` so `nvoos:doctor` can tell an
	| operator to migrate instead of failing on a missing column.
	|
	*/
	'contract_version'     => (int) env( 'NVOOS_CONTRACT_VERSION', 1 ),
	'schema_version'       => (int) env( 'NVOOS_SCHEMA_VERSION', 1 ),

	/*
	|--------------------------------------------------------------------------
	| Media uploads
	|--------------------------------------------------------------------------
	|
	| Uploads live on their own disk because the media library must serve
	| public URLs; the general storage disk may be private (S3, local).
	|
	*/
	'media_disk'           => env( 'NVOOS_MEDIA_DISK', 'public' ),
	'upload_max_bytes'     => (int) env( 'NVOOS_UPLOAD_MAX_BYTES', 10485760 ),

	/*
	|--------------------------------------------------------------------------
	| Pro toolkit manifests
	|--------------------------------------------------------------------------
	|
	| Directory of JSON toolkit manifests. Empty falls back to
	| resources/pro-toolkits in the app.
	|
	*/
	'toolkit_manifests_path' => env( 'NVOOS_TOOLKIT_MANIFESTS', '' ),

	/*
	|--------------------------------------------------------------------------
	| Feature Flags
	|--------------------------------------------------------------------------
	*/
	'enable_high_token_model_switch' => (bool) env( 'NVOOS_HIGH_TOKEN_MODEL_SWITCH', true ),
	'enable_multi_agent_teams'       => (bool) env( 'NVOOS_MULTI_AGENT_TEAMS', true ),
	// ACP bridge (Proposal 208): on by default to match the settings catalogue
	// and WordPress field default; the routes still require authentication and
	// an estate/assistant scope.
	'enable_acp_server'              => (bool) env( 'NVOOS_ACP_SERVER', true ),
	'enable_a2a_server'              => (bool) env( 'NVOOS_A2A_SERVER', false ),
	'enable_chat_memory'             => (bool) env( 'NVOOS_CHAT_MEMORY', true ),

	/*
	|--------------------------------------------------------------------------
	| REST API Visibility
	|--------------------------------------------------------------------------
	*/
	'rest_enable_assistant_list'   => true,
	'rest_enable_assistant_create' => false,
	'rest_enable_assistant_delete' => false,

	/*
	|--------------------------------------------------------------------------
	| Cache & Queue Configuration
	|--------------------------------------------------------------------------
	*/
	'cache_store'      => env( 'NVOOS_CACHE_STORE', env( 'CACHE_STORE', 'redis' ) ),
	'queue_connection' => env( 'NVOOS_QUEUE_CONNECTION', env( 'OOS_QUEUE_CONNECTION', env( 'QUEUE_CONNECTION', 'database' ) ) ),
	'storage_disk'     => env( 'NVOOS_STORAGE_DISK', env( 'FILESYSTEM_DISK', 'public' ) ),

	/*
	|--------------------------------------------------------------------------
	| Settings Database Table
	|--------------------------------------------------------------------------
	|
	| Table name for runtime-overridden settings. The SettingsStore adapter
	| reads from config first, then this table for admin-saved overrides.
	|
	*/
	'settings_table' => env( 'NVOOS_SETTINGS_TABLE', 'nvoos_settings' ),

	/*
	|--------------------------------------------------------------------------
	| Assistants Database Table
	|--------------------------------------------------------------------------
	|
	| The adapter reads one column from the app-owned assistant table: the
	| estate a trace run belongs to (Proposal 152 §9.3). Configurable because
	| the table belongs to the application, not to this package.
	|
	*/
	'assistants_table' => env( 'NVOOS_ASSISTANTS_TABLE', 'assistants' ),

	/*
	|--------------------------------------------------------------------------
	| Pro Entitlement
	|--------------------------------------------------------------------------
	|
	| The WordPress licence record does not exist outside WordPress. Choose a
	| driver explicitly: allow (development/CI), deny (base-only), or config
	| (only the features listed below). Unknown drivers fail closed. The
	| commercial source is wired behind this same contract later.
	|
	*/
	'pro_entitlement' => array(
		/*
		 * Driver: allow | deny | config | license.
		 *
		 * `license` resolves against the commercial licence server — the same
		 * endpoint the WordPress plugin uses — keyed on `instance_id` instead
		 * of a site URL. The configuration drivers cover development, CI and
		 * fail-closed deployments. Unknown drivers fail closed.
		 */
		'driver'      => env( 'NVOOS_PRO_ENTITLEMENT_DRIVER', 'allow' ),

		// Plan label reported by the configuration drivers.
		'plan'        => env( 'NVOOS_PRO_PLAN', 'compliance' ),

		// Operator overrides, applied last in every driver. An explicit
		// entry wins in both directions.
		'features'    => array(),

		// --- `license` driver -------------------------------------------
		'license_key' => env( 'NVOOS_PRO_LICENSE_KEY', '' ),
		'server_url'  => env( 'NVOOS_PRO_LICENSE_SERVER', 'https://nvdigitalsolutions.com/api/licenses' ),

		// Stable identity for this installation. Defaults to the app URL
		// when null, which is what the licence server would see anyway.
		'instance_id' => env( 'NVOOS_PRO_LICENSE_INSTANCE_ID' ),
		'product'     => env( 'NVOOS_PRO_LICENSE_PRODUCT', 'mcp-ai-wpoos-pro' ),

		// Seconds a valid answer stays fresh, a negative answer stays
		// cached, and a stale answer may survive refresh failures.
		'ttl'         => (int) env( 'NVOOS_PRO_LICENSE_TTL', 43200 ),
		'denied_ttl'  => (int) env( 'NVOOS_PRO_LICENSE_DENIED_TTL', 300 ),
		'grace_ttl'   => (int) env( 'NVOOS_PRO_LICENSE_GRACE_TTL', 604800 ),
		'timeout'     => (int) env( 'NVOOS_PRO_LICENSE_TIMEOUT', 10 ),
	),

	/*
	|--------------------------------------------------------------------------
	| Read-only deployment profile
	|--------------------------------------------------------------------------
	|
	| Blocks state-changing tools at the last pre-dispatch point. Intended for
	| staging mirrors, demos and audit-only access. Tools that declare no
	| capability flags are blocked by default — "I could not tell whether this
	| writes" is not a reason to let it write. Allowlist the slugs you trust.
	|
	| `gated_flags` defaults to the canonical list, which mirrors the WordPress
	| chat profile's. Replace the value to override it; the guard normalises
	| underscore and hyphen spellings either way.
	|
	*/
	'read_only' => array(
		'enabled'          => (bool) env( 'NVOOS_READ_ONLY', false ),
		'gated_flags'      => \Nvoos\Core\Application\Tool\ReadOnlyToolGuard::DEFAULT_GATED_FLAGS,
		'allowed_slugs'    => array(),
		'block_undeclared' => (bool) env( 'NVOOS_READ_ONLY_BLOCK_UNDECLARED', true ),
	),

	/*
	|--------------------------------------------------------------------------
	| Per-user chat profiles
	|--------------------------------------------------------------------------
	|
	| WordPress lets each user carry a chat profile (`write` or `read-only`).
	| The resolved profile is enforced at the same pre-dispatch point as the
	| deployment-wide read-only switch above, so a blocked write is denied
	| rather than confirmed.
	|
	| On by default: a user with no personal selection resolves to `write`, so
	| the feature changes nothing until someone chooses a restrictive profile.
	| `default` is the site fallback for those users. `block_undeclared` keeps
	| the MCP pessimistic default — a tool that declares no capability flags is
	| assumed to write.
	|
	*/
	'chat_profiles' => array(
		'enabled'          => (bool) env( 'NVOOS_CHAT_PROFILES', true ),
		'default'          => (string) env( 'NVOOS_CHAT_PROFILE_DEFAULT', 'write' ),
		'block_undeclared' => (bool) env( 'NVOOS_CHAT_PROFILES_BLOCK_UNDECLARED', true ),
	),

	/*
	|--------------------------------------------------------------------------
	| Necessity gate
	|--------------------------------------------------------------------------
	|
	| Refuses tool calls the task does not need: a delete with no target, mail
	| with no recipient, a search with no query. Read-only tools without
	| dangerous capability flags pass without being classified.
	|
	| Off by default, like the read-only profile — it changes what the model is
	| allowed to do, so turning it on is a deployment decision. WordPress runs
	| the same matrix through `WP_MCP_AI_Necessity_Gate`.
	|
	*/
	'necessity_gate' => array(
		'enabled' => (bool) env( 'NVOOS_NECESSITY_GATE', false ),
	),

	/*
	|--------------------------------------------------------------------------
	| Paper Store root
	|--------------------------------------------------------------------------
	|
	| Flat-file Paper Store collections live here: one JSON file per record at
	| `{root}/{collection}/{id}.json`, the same layout WordPress uses. Null means
	| `storage_path('paper-store')`.
	|
	*/
	'paper_store_root' => env( 'NVOOS_PAPER_STORE_ROOT' ),

	/*
	|--------------------------------------------------------------------------
	| Autonomous orchestration state
	|--------------------------------------------------------------------------
	|
	| The loop tools share a session record and an append-only call log
	| (Proposal 164 section 164.78): one JSON file per session id, and one
	| JSON-lines file per session id for the calls. Null means
	| `storage_path('autonomous-sessions')` and `storage_path('execution-history')`.
	|
	*/
	'autonomous_sessions_root' => env( 'NVOOS_AUTONOMOUS_SESSIONS_ROOT' ),
	'execution_history_root'   => env( 'NVOOS_EXECUTION_HISTORY_ROOT' ),

	/*
	|--------------------------------------------------------------------------
	| Pro Schedules Root
	|--------------------------------------------------------------------------
	|
	| The scheduler tools keep definitions, run history and result envelopes
	| in one JSON file per schedule id (Proposal 164 section 164.80). Null
	| means `storage_path('schedules')`.
	|
	*/
	'schedules_root' => env( 'NVOOS_SCHEDULES_ROOT' ),

	/*
	|--------------------------------------------------------------------------
	| Console Feature Map
	|--------------------------------------------------------------------------
	|
	| Keys the Complete Console's nav reads (GET /api/v1/features). WordPress
	| addon surfaces are disabled on a pure Laravel runtime until their
	| endpoints are ported (Proposal 090-B, Phase 4).
	|
	*/
	/*
	|--------------------------------------------------------------------------
	| Security posture controls
	|--------------------------------------------------------------------------
	|
	| The shared signal catalogue (lib/core `SecuritySignalCatalogue`) scores
	| both runtimes. These keys are the Laravel side's inputs; a value that
	| cannot be met honestly scores as a finding rather than being skipped.
	|
	| `hsts_max_age` is what this app can *claim*; the console proxy owns the
	| actual header and currently ships a 1-day ramp.
	|
	*/
	'security' => array(
		'hsts_max_age'         => (int) env( 'NVOOS_HSTS_MAX_AGE', 0 ),
		'headers'              => filter_var( env( 'NVOOS_SECURITY_HEADERS', 'true' ), FILTER_VALIDATE_BOOLEAN ),
		'csp_frame_ancestors'  => (string) env( 'NVOOS_CSP_FRAME_ANCESTORS', '' ),
		'audit_retention_days' => (int) env( 'NVOOS_AUDIT_RETENTION_DAYS', 30 ),

		// AI-safety input guard. `mode` is log (flag only) | warn | block; `warn`
		// blocks jailbreak and prompt injection but lets a diversion through.
		//
		// Both are on by default, and neither changes what the model sees:
		//  - `pii_filter` redacts user turns as they enter the *session log*. The
		//    message that reaches the provider is untouched, so a user quoting
		//    their own phone number still gets an answer. That is narrower than
		//    WordPress, whose `pii_filter_side` defaults to `both` and scrubs the
		//    request before the model and the response before the client;
		//    payload-side redaction is not ported yet.
		//  - the detector runs in `log` mode, which records a verdict and never
		//    blocks — the same posture as WordPress's default `flag` action.
		//    Promote to `warn` per deployment once the log is quiet.
		// Leaving these off meant a default install wrote raw user PII to the
		// session log and had no injection telemetry at all.
		'prompt_injection_detector'    => filter_var( env( 'NVOOS_PROMPT_INJECTION_DETECTOR', 'true' ), FILTER_VALIDATE_BOOLEAN ),
		'prompt_injection_mode'        => (string) env( 'NVOOS_PROMPT_INJECTION_MODE', 'log' ),
		'prompt_injection_sensitivity' => (string) env( 'NVOOS_PROMPT_INJECTION_SENSITIVITY', 'medium' ),
		'pii_filter'                   => filter_var( env( 'NVOOS_PII_FILTER', 'true' ), FILTER_VALIDATE_BOOLEAN ),

		// AI-safety output guard. Off by default, and that is a posting decision
		// rather than an oversight: while this is on the chat stream is buffered
		// to a single final message instead of token deltas, because a guard at
		// the end of a stream cannot retract what it already sent. Turning it on
		// therefore swaps streaming for screening. `mode` is log | warn | block;
		// `warn` prefixes the response, `block` withholds it.
		'output_guard'                 => filter_var( env( 'NVOOS_OUTPUT_GUARD', 'false' ), FILTER_VALIDATE_BOOLEAN ),
		'output_guard_mode'            => (string) env( 'NVOOS_OUTPUT_GUARD_MODE', 'warn' ),
		'output_guard_strictness'      => (string) env( 'NVOOS_OUTPUT_GUARD_STRICTNESS', 'medium' ),

		// Harness trace capture master switch. On by default so a profile that
		// asks for traces gets them; the per-assistant `trace_capture.enabled`
		// is still the gate that decides whether anything is written, and
		// `trace_capture.retention_runs` (clamped 10-200) bounds the history.
		'trace_capture'                => filter_var( env( 'NVOOS_TRACE_CAPTURE', 'true' ), FILTER_VALIDATE_BOOLEAN ),
	),

	'features' => array(
		'crm'                => false,
		'project_management' => true,
		'calendar_booking'   => false,
		'fnb'                => false,
		'ecommerce'          => false,
		'ezuite'             => false,
		'shopify_sync'       => false,
		'flowhub'            => false,
		// The teams catalogue is readable, but the multi-agent orchestration
		// engine is not ported, so the runtime cannot execute a team. Flip
		// this only alongside a real orchestration implementation.
		'multi_agent_teams'  => false,
		'content_records'    => false,
		'knowledge_graph'    => false,
		'docs_hub'           => false,
		'media_studio'       => false,
		'document_editor'    => false,
		// The OKF knowledge drawer reads bundles from storage; browse, concept
		// and search are served. Grant-backed /okf/skills is honest-empty.
		'okf'                => true,
	),

	/*
	|--------------------------------------------------------------------------
	| Connected apps (Class C discovery — 090-i Phase 4)
	|--------------------------------------------------------------------------
	|
	| The four console keys that belong to separate NV oOS products —
	| `contentGraph`, `docsHub`, `mediaStudio`, `documentEditor` — are never
	| reimplemented on this runtime (ADR-11). Point each at the product's REST
	| base and the runtime probes it once, caches the answer, and reports the
	| URL through the capability manifest (`endpoint_urls` + a flipped
	| `endpoints` entry). An unconfigured key stays unavailable with the
	| `external-product` reason.
	|
	| `url` is the product's REST base, e.g.
	| `https://docs.example.com/wp-json/nvoos-docs/v1`. `probe` is the relative
	| path appended for the health check (defaults per product); `token` is an
	| optional bearer credential for a protected product. The probe resolves the
	| hostname and validates every address (refusing private/reserved ranges),
	| pins the validated address for the request, follows no redirects and
	| requires HTTPS for any non-loopback host. The token never appears in the
	| manifest.
	|
	*/
	'connected_apps' => array(
		'contentGraph' => array(
			'url' => env( 'NVOOS_CONTENT_GRAPH_URL', '' ),
			'probe' => '/graph',
			'token' => env( 'NVOOS_CONTENT_GRAPH_TOKEN', '' ),
		),
		'docsHub' => array(
			'url' => env( 'NVOOS_DOCS_HUB_URL', '' ),
			'probe' => '/health',
			'token' => env( 'NVOOS_DOCS_HUB_TOKEN', '' ),
		),
		'mediaStudio' => array(
			'url' => env( 'NVOOS_MEDIA_STUDIO_URL', '' ),
			'probe' => '/health',
			'token' => env( 'NVOOS_MEDIA_STUDIO_TOKEN', '' ),
		),
		'documentEditor' => array(
			'url' => env( 'NVOOS_DOCUMENT_EDITOR_URL', '' ),
			'probe' => '/health',
			'token' => env( 'NVOOS_DOCUMENT_EDITOR_TOKEN', '' ),
		),
	),

	// Probe result cache (seconds) and timeouts. Failures are cached too, so an
	// unreachable product cannot slow every console boot.
	'connected_apps_ttl' => (int) env( 'NVOOS_CONNECTED_APPS_TTL', 300 ),
	'connected_apps_timeout' => (int) env( 'NVOOS_CONNECTED_APPS_TIMEOUT', 2 ),
	'connected_apps_connect_timeout' => (int) env( 'NVOOS_CONNECTED_APPS_CONNECT_TIMEOUT', 1 ),

	/*
	|--------------------------------------------------------------------------
	| Mesh API Key
	|--------------------------------------------------------------------------
	|
	| Shared secret for mesh-network authentication. Mesh-authenticated
	| requests have full administrative access.
	|
	*/
	'mesh_api_key' => env( 'NVOOS_MESH_API_KEY', '' ),

	/*
	|--------------------------------------------------------------------------
	| Scoped database access (Proposal 167)
	|--------------------------------------------------------------------------
	|
	| Off by default. A scope is a grant: which connection, which relations,
	| which columns, which tiers, and which principals. An assistant never
	| chooses any of that — at most it names a scope id, and the executor
	| refuses when the calling principal does not hold it.
	|
	| The read guarantee does not depend on this file: a read runs inside
	| BEGIN READ ONLY, on prepared statements, against the role named in
	| `username`. Point that at a SELECT-only role; a read scope is refused
	| on a connection whose probe says the role can write.
	|
	| The write path and raw SQL are separate grants (`propose_write`,
	| `apply_write`, `raw_sql`) and stay off unless a scope names the tier.
	| The Laravel runtime has no approval surface, so the two-phase write
	| path remains WordPress-only.
	|
	*/
	'database' => array(
		'enabled'       => (bool) env( 'NVOOS_DATABASE_ENABLED', false ),

		// HMAC key for keyset cursors. Rotating it invalidates outstanding cursors.
		'cursor_secret' => env( 'NVOOS_DATABASE_CURSOR_SECRET', env( 'APP_KEY', 'nvoos-database-cursor' ) ),

		'connections'   => array(
			// 'reporting' => array(
			// 'label'    => 'Reporting',
			// 'engine'   => 'pgsql',
			// 'host'     => env( 'NVOOS_DB_REPORTING_HOST', '127.0.0.1' ),
			// 'port'     => 5432,
			// 'database' => 'reporting',
			// 'username' => env( 'NVOOS_DB_REPORTING_USER' ),
			// 'password' => env( 'NVOOS_DB_REPORTING_PASSWORD' ),
			// 'sslmode'  => 'require',
			// 'role'     => 'nvoos_reader',
			// ),
		),

		'scopes'        => array(
			// 'analyst' => array(
			// 'label'      => 'Analyst',
			// 'connection' => 'reporting',
			// 'schemas'    => array( 'reporting' ),
			// 'tables'     => array( 'reporting.orders', 'reporting.customers' ),
			// 'columns'    => array(
			// 'reporting.customers' => array(
			// 'sensitive'  => array( 'email' ),
			// 'searchable' => array( 'name' ),
			// ),
			// ),
			// 'row_filter' => array(
			// array(
			// 'relation'   => 'reporting.orders',
			// 'column'     => 'tenant_id',
			// 'op'         => 'eq',
			// 'value_from' => 'scope_tenant',
			// ),
			// ),
			// 'tiers'      => array( 'metadata', 'read' ),
			// 'limits'     => array( 'max_rows' => 500, 'timeout_ms' => 5000 ),
			// 'principals' => array( 'assistant:12', 'user:*' ),
			// ),
		),

		'write_path'    => false,
		'raw_sql'       => false,

		/*
		 * Where the audit trail lives.
		 *
		 * The append-only `oos_database_audit` ledger (package migration
		 * 2026_01_01_000011). Always bound: a readiness row is either true in
		 * the default container or it is not, so `db_audit_tail` must be
		 * constructible whether or not the toolkit has a connection. Nothing is
		 * pruned by the library: bounding the table by `ts` is the operator's
		 * decision, which is what an audit trail requires.
		 */
		'audit'         => array(
			'table' => env( 'NVOOS_DATABASE_AUDIT_TABLE', 'oos_database_audit' ),
		),
	),

	/*
	 * Places directory (the forge's Places preset).
	 *
	 * The path prefixes must match the routes the forged Astro app emits; a
	 * redirect map built from a different shape than the routes is a failure
	 * this track has already shipped once. `landing_min_places` is the
	 * search-quality floor: a facet with fewer places stays a count in the rail
	 * and does not become a crawlable page.
	 *
	 * The provider keys are the WordPress option names verbatim, because
	 * `PlaceProviderConfig::fromArray()` reads them and two hosts with two
	 * spellings is how a partner id silently stops applying. A row in
	 * `nvoos_settings` overrides the file default for the same key.
	 *
	 * `tripadvisor_api_key` is a credential, but its value never leaves this
	 * host: the config object collapses it to a boolean.
	 */
	'places'        => array(
		'paths'              => array(
			'base'           => env( 'NVOOS_PLACES_BASE', '/places' ),
			'categories'     => env( 'NVOOS_PLACES_CATEGORIES', '/what-to-do' ),
			'locations'      => env( 'NVOOS_PLACES_LOCATIONS', '/where-to-go' ),
			'hide_locations' => (bool) env( 'NVOOS_PLACES_HIDE_LOCATIONS', false ),
		),
		'landing_min_places' => (int) env( 'NVOOS_PLACES_LANDING_MIN', 5 ),
		'providers'          => array(
			'tripadvisor_partner_id'   => env( 'NVOOS_PLACES_TRIPADVISOR_PARTNER_ID', '' ),
			'tripadvisor_tracking_url' => env( 'NVOOS_PLACES_TRIPADVISOR_TRACKING_URL', '' ),
			'tripadvisor_display_mode' => env( 'NVOOS_PLACES_TRIPADVISOR_DISPLAY_MODE', 'link_only' ),
			'tripadvisor_language'     => env( 'NVOOS_PLACES_TRIPADVISOR_LANGUAGE', 'en' ),
			'tripadvisor_api_key'      => env( 'NVOOS_PLACES_TRIPADVISOR_API_KEY', '' ),
			'booking_affiliate_id'     => env( 'NVOOS_PLACES_BOOKING_AFFILIATE_ID', '' ),
			'booking_label'            => env( 'NVOOS_PLACES_BOOKING_LABEL', '' ),
			'booking_currency'         => env( 'NVOOS_PLACES_BOOKING_CURRENCY', '' ),
			'booking_language'         => env( 'NVOOS_PLACES_BOOKING_LANGUAGE', '' ),
			'ubereats_tracking_url'    => env( 'NVOOS_PLACES_UBEREATS_TRACKING_URL', '' ),
			'ubereats_affiliate_id'    => env( 'NVOOS_PLACES_UBEREATS_AFFILIATE_ID', '' ),
			'ubereats_affiliate_param' => env( 'NVOOS_PLACES_UBEREATS_AFFILIATE_PARAM', '' ),
		),
	),

	/*
	 * ML storage and orchestration (Proposal 176 E10).
	 *
	 * `tenant_id` scopes every model and alias query. The default 0 is correct
	 * for single-tenant installs and keeps the unique alias constraint
	 * meaningful without a nullable tenant column.
	 */
	'ml'            => array(
		'tenant_id' => (int) env( 'NVOOS_ML_TENANT_ID', 0 ),
	),

	/*
	 * Agent Client Protocol bridge (Proposal 208; durability + projection
	 * Proposal 209).
	 *
	 * Sessions live in `nvoos_acp_sessions` when the table exists; the cache
	 * store remains an explicit fallback (`store=cache`) or for installs that
	 * have not migrated yet. The default 30-day TTL matches the WordPress host's
	 * table-backed retention so previous conversations stay loadable across days.
	 * Inline writes project each session into `nvoos_transcripts` (best effort)
	 * unless `transcript_projection` is disabled. Permission requests are
	 * short-lived (the approval broker polls for 120 s).
	 */
	'acp'           => array(
		'session_ttl'           => (int) env( 'NVOOS_ACP_SESSION_TTL', 2592000 ),
		'permission_ttl'        => (int) env( 'NVOOS_ACP_PERMISSION_TTL', 180 ),
		'store'                 => (string) env( 'NVOOS_ACP_STORE', 'database' ),
		'transcript_projection' => filter_var( env( 'NVOOS_ACP_TRANSCRIPT_PROJECTION', 'true' ), FILTER_VALIDATE_BOOLEAN ),
		'reconcile_batch'       => (int) env( 'NVOOS_ACP_RECONCILE_BATCH', 100 ),
	),

);
