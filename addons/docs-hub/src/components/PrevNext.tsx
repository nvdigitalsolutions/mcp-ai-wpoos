// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * PrevNext — bottom-of-page navigation links.
 *
 * @since 1.0.0
 */

import { Link } from 'react-router-dom';
import { __, format } from '../i18n';

interface NavRef {
	slug: string;
	title: string;
}

interface PrevNextProps {
	prev: NavRef | null | undefined;
	next: NavRef | null | undefined;
}

export default function PrevNext( { prev, next }: PrevNextProps ) {
	if ( ! prev && ! next ) {
		return null;
	}

	return (
		<nav className="dh-prev-next" aria-label={ __( 'Page navigation' ) }>
			{ prev ? (
				<Link
					to={ `/${ prev.slug }` }
					className="dh-prev-next-link dh-prev-next-link--prev"
					aria-label={ format( __( 'Previous: %s' ), prev.title ) }
				>
					<span className="dh-prev-next-direction">{ __( '← Previous' ) }</span>
					<span className="dh-prev-next-title">{ prev.title }</span>
				</Link>
			) : (
				<div /> /* spacer */
			) }

			{ next && (
				<Link
					to={ `/${ next.slug }` }
					className="dh-prev-next-link dh-prev-next-link--next"
					aria-label={ format( __( 'Next: %s' ), next.title ) }
				>
					<span className="dh-prev-next-direction">{ __( 'Next →' ) }</span>
					<span className="dh-prev-next-title">{ next.title }</span>
				</Link>
			) }
		</nav>
	);
}
