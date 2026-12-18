// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview AssistantButton — header "Ask AI" button that opens the assistant drawer.
 *
 * Rendered only when `config.assistant_enabled` is true.
 *
 * @since 0.11.0
 */

import { __ } from '../i18n';

interface AssistantButtonProps {
	onClick: () => void;
}

export default function AssistantButton( { onClick }: AssistantButtonProps ) {
	return (
		<button type="button" className="dh-assistant-toggle" aria-haspopup="dialog" onClick={ onClick }>
			{ __( 'Ask AI' ) }
		</button>
	);
}
