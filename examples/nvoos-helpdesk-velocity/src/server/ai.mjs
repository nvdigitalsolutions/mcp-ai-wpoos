// SPDX-License-Identifier: MIT
/**
 * @fileoverview Optional AI drafting through any OpenAI-compatible chat-completions
 * endpoint. Disabled unless both base URL and API key are configured.
 *
 * Privacy: only the public ticket transcript and subject are sent. Internal
 * notes, customer email addresses, and attachments never leave the server.
 */

import { ApiError } from './util.mjs';

function transcript(messages) {
  return messages
    .filter((message) => message.visibility === 'public' && message.body)
    .slice(-12)
    .map((message) => {
      const who = message.direction === 'inbound' ? 'Customer' : 'Agent';
      return `${who}: ${String(message.body).slice(0, 2_000)}`;
    })
    .join('\n\n')
    .slice(-12_000);
}

export async function suggestDraft({ config, ticket, messages }) {
  if (!config.ai.enabled) {
    throw new ApiError(501, 'ai_not_configured', 'AI drafting is not configured.');
  }
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), config.ai.timeoutMs);
  const system = [
    'You are a senior customer-support agent.',
    'Write the next reply to the customer in the same language as the conversation.',
    'Use only facts present in the ticket. Never invent policies, prices, ETAs, refunds, or commitments.',
    'If information is missing, ask one or two precise clarifying questions.',
    'Be concise, warm, and specific. Do not include a subject line, markdown fences, or meta commentary.',
    'Return only the reply body.',
  ].join(' ');

  const userPrompt = [
    `Ticket: T-${ticket.number}`,
    `Subject: ${ticket.subject}`,
    `Priority: ${ticket.priority}`,
    `Status: ${ticket.status}`,
    '',
    'Conversation (oldest to newest):',
    transcript(messages),
  ].join('\n');

  let response;
  try {
    response = await fetch(`${config.ai.baseUrl}/chat/completions`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${config.ai.apiKey}`,
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({
        model: config.ai.model,
        messages: [
          { role: 'system', content: system },
          { role: 'user', content: userPrompt },
        ],
        temperature: 0.3,
        max_tokens: 600,
      }),
      signal: controller.signal,
    });
  } catch (error) {
    const reason = error?.name === 'AbortError' ? 'timeout' : 'network';
    throw new ApiError(502, 'ai_upstream_error', `The AI provider is unavailable (${reason}).`);
  } finally {
    clearTimeout(timer);
  }

  if (!response.ok) {
    throw new ApiError(502, 'ai_upstream_error', 'The AI provider rejected the request.');
  }
  let payload;
  try {
    payload = await response.json();
  } catch {
    throw new ApiError(502, 'ai_upstream_error', 'The AI provider returned an invalid response.');
  }
  const draft = String(payload?.choices?.[0]?.message?.content || '').trim();
  if (!draft) throw new ApiError(502, 'ai_upstream_error', 'The AI provider returned an empty draft.');

  return {
    draft: draft.slice(0, 4_000),
    model: config.ai.model,
    note: 'AI-generated draft. Review before sending.',
  };
}
