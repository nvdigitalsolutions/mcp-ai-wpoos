// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview NV oOS Docs Hub — Docs Editor screen script.
 *
 * Talks to the nvoos-docs/v1 editor endpoints with the localized
 * window.NVOOS_DH_EDITOR config (restBase, restNonce, canUpload, strings).
 * All behaviour lives here — the admin page ships no inline <script>.
 *
 * @since 0.12.0
 */
( function () {
	'use strict';

	var cfg  = window.NVOOS_DH_EDITOR || {};
	var root = document.getElementById( 'nvoos-docs-editor' );
	if ( ! root || ! cfg.restBase ) {
		return;
	}

	var strings  = cfg.strings || {};
	var restBase = String( cfg.restBase ).replace( /\/+$/, '' );

	var state = {
		slug: '',
		relativePath: '',
		remote: null,
		isNew: true,
		pages: [],
		revisions: [],
		unknownFrontmatter: {},
		verificationExtra: {},
		dirty: false,
		busy: false,
		lintTimer: null,
		previewRequest: 0,
		pollTimer: null,
		pollAttempts: 0
	};

	function byId( id ) {
		return document.getElementById( id );
	}

	var els = {
		pageSearch: byId( 'nvoos-dh-page-search' ),
		pageList: byId( 'nvoos-dh-page-list' ),
		pageCount: byId( 'nvoos-dh-page-count' ),
		newPage: byId( 'nvoos-dh-new-page' ),
		form: byId( 'nvoos-dh-editor-form' ),
		title: byId( 'nvoos-dh-title' ),
		description: byId( 'nvoos-dh-description' ),
		slug: byId( 'nvoos-dh-slug' ),
		order: byId( 'nvoos-dh-order' ),
		status: byId( 'nvoos-dh-status' ),
		type: byId( 'nvoos-dh-type' ),
		tags: byId( 'nvoos-dh-tags' ),
		keywords: byId( 'nvoos-dh-keywords' ),
		audience: byId( 'nvoos-dh-audience' ),
		owner: byId( 'nvoos-dh-owner' ),
		verificationStatus: byId( 'nvoos-dh-verification-status' ),
		verificationExpires: byId( 'nvoos-dh-verification-expires' ),
		hidden: byId( 'nvoos-dh-hidden' ),
		noindex: byId( 'nvoos-dh-noindex' ),
		searchable: byId( 'nvoos-dh-searchable' ),
		boost: byId( 'nvoos-dh-boost' ),
		aliases: byId( 'nvoos-dh-aliases' ),
		content: byId( 'nvoos-dh-content' ),
		message: byId( 'nvoos-dh-message' ),
		newSlug: byId( 'nvoos-dh-new-slug' ),
		rename: byId( 'nvoos-dh-rename' ),
		savePublish: byId( 'nvoos-dh-save-publish' ),
		saveDraft: byId( 'nvoos-dh-save-draft' ),
		previewToggle: byId( 'nvoos-dh-preview-toggle' ),
		insertMedia: byId( 'nvoos-dh-insert-media' ),
		propose: byId( 'nvoos-dh-propose-submit' ),
		saveState: byId( 'nvoos-dh-save-state' ),
		statusBox: byId( 'nvoos-dh-editor-status' ),
		remoteNotice: byId( 'nvoos-dh-remote-notice' ),
		prResult: byId( 'nvoos-dh-pr-result' ),
		rebuildStatus: byId( 'nvoos-dh-rebuild-status' ),
		lint: byId( 'nvoos-dh-lint' ),
		preview: byId( 'nvoos-dh-preview' ),
		previewBody: byId( 'nvoos-dh-preview-body' ),
		revisionsEmpty: byId( 'nvoos-dh-revisions-empty' ),
		revisionList: byId( 'nvoos-dh-revision-list' ),
		diff: byId( 'nvoos-dh-diff' ),
		diffTitle: byId( 'nvoos-dh-diff-title' ),
		diffBody: byId( 'nvoos-dh-diff-body' )
	};

	/* -----------------------------------------------------------------
	 * REST helper
	 * --------------------------------------------------------------- */

	function messageOf( err, fallback ) {
		if ( err && err.message ) {
			return err.message;
		}
		return fallback || strings.requestFailed || 'Request failed.';
	}

	function formatTemplate( template, values ) {
		var out = String( template || '' );
		Object.keys( values || {} ).forEach( function ( key ) {
			out = out.split( '%' + key + '$s' ).join( String( values[ key ] ) );
		} );
		return out;
	}

	function api( path, options ) {
		options = options || {};
		var init = {
			method: options.method || 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.restNonce }
		};
		if ( options.body ) {
			init.headers[ 'Content-Type' ] = 'application/json';
			init.body = JSON.stringify( options.body );
		}
		return fetch( restBase + path, init ).then( function ( response ) {
			return response.json().catch( function () {
				return null;
			} ).then( function ( data ) {
				if ( ! response.ok ) {
					var error = new Error( data && data.message ? data.message : ( strings.requestFailed || 'Request failed.' ) );
					error.code   = data && data.code ? data.code : '';
					error.status = response.status;
					throw error;
				}
				return data;
			} );
		} );
	}

	/* -----------------------------------------------------------------
	 * Status + busy UI
	 * --------------------------------------------------------------- */

	function setStatus( message, isError ) {
		if ( ! els.statusBox ) {
			return;
		}
		var p = els.statusBox.querySelector( 'p' );
		if ( ! message ) {
			els.statusBox.hidden = true;
			if ( p ) {
				p.textContent = '';
			}
			return;
		}
		els.statusBox.className = 'notice nvoos-dh-editor-status ' + ( isError ? 'notice-error' : 'notice-success' );
		if ( p ) {
			p.textContent = message;
		}
		els.statusBox.hidden = false;
	}

	function clearStatus() {
		setStatus( '', false );
	}

	function setSaveState( text ) {
		if ( els.saveState ) {
			els.saveState.textContent = text || '';
		}
	}

	function setBusy( busy ) {
		state.busy = !! busy;
		if ( els.savePublish ) {
			els.savePublish.disabled = state.busy;
		}
		if ( els.saveDraft ) {
			els.saveDraft.disabled = state.busy;
		}
		if ( els.propose ) {
			els.propose.disabled = state.busy;
		}
		if ( els.rename ) {
			els.rename.disabled = state.busy || state.isNew || !! state.remote;
		}
	}

	function setMode() {
		var isRemote = !! state.remote;
		if ( els.slug ) {
			els.slug.readOnly = ! state.isNew;
		}
		if ( els.rename ) {
			els.rename.disabled = state.isNew || state.busy || isRemote;
		}
		if ( els.newSlug ) {
			els.newSlug.disabled = state.isNew || isRemote;
		}
		if ( els.savePublish ) {
			els.savePublish.hidden = isRemote;
		}
		if ( els.saveDraft ) {
			els.saveDraft.hidden = isRemote;
		}
		if ( els.insertMedia ) {
			els.insertMedia.hidden = isRemote;
		}
		if ( els.propose ) {
			els.propose.hidden = ! isRemote;
		}
		if ( els.remoteNotice ) {
			var noticeText = els.remoteNotice.querySelector( 'p' );
			if ( isRemote && state.remote.owner && state.remote.repo ) {
				els.remoteNotice.hidden = false;
				if ( noticeText ) {
					noticeText.textContent = formatTemplate( strings.remoteNotice || '', {
						1: state.remote.owner,
						2: state.remote.repo
					} );
				}
			} else {
				els.remoteNotice.hidden = true;
				if ( noticeText ) {
					noticeText.textContent = '';
				}
			}
		}
	}

	/* -----------------------------------------------------------------
	 * Frontmatter mapping
	 * --------------------------------------------------------------- */

	var KNOWN_KEYS = [
		'title', 'description', 'slug', 'order', 'status', 'type', 'tags',
		'keywords', 'audience', 'owner', 'verification', 'hidden', 'noindex',
		'searchable', 'boost', 'aliases'
	];

	function splitList( value ) {
		return String( value || '' ).split( /[,\n]/ ).map( function ( item ) {
			return item.trim();
		} ).filter( function ( item ) {
			return item.length > 0;
		} );
	}

	function joinList( list ) {
		return Array.isArray( list ) ? list.join( ', ' ) : '';
	}

	function extractUnknown( fm ) {
		var unknown = {};
		if ( ! fm || typeof fm !== 'object' ) {
			return unknown;
		}
		Object.keys( fm ).forEach( function ( key ) {
			if ( KNOWN_KEYS.indexOf( key ) === -1 ) {
				unknown[ key ] = fm[ key ];
			}
		} );
		return unknown;
	}

	function ensureOption( select, value ) {
		if ( ! select || ! value ) {
			return;
		}
		for ( var i = 0; i < select.options.length; i++ ) {
			if ( select.options[ i ].value === value ) {
				return;
			}
		}
		var option = document.createElement( 'option' );
		option.value = value;
		option.textContent = value;
		select.appendChild( option );
	}

	function collectFrontmatter() {
		var fm = {};
		Object.keys( state.unknownFrontmatter ).forEach( function ( key ) {
			fm[ key ] = state.unknownFrontmatter[ key ];
		} );
		if ( els.title.value.trim() ) {
			fm.title = els.title.value.trim();
		}
		if ( els.description.value.trim() ) {
			fm.description = els.description.value.trim();
		}
		if ( els.order.value !== '' && ! isNaN( parseInt( els.order.value, 10 ) ) ) {
			fm.order = parseInt( els.order.value, 10 );
		}
		if ( els.status.value ) {
			fm.status = els.status.value;
		}
		if ( els.type.value ) {
			fm.type = els.type.value;
		}
		var tags = splitList( els.tags.value );
		if ( tags.length ) {
			fm.tags = tags;
		}
		var keywords = splitList( els.keywords.value );
		if ( keywords.length ) {
			fm.keywords = keywords;
		}
		var audience = splitList( els.audience.value );
		if ( audience.length ) {
			fm.audience = audience;
		}
		if ( els.owner.value.trim() ) {
			fm.owner = els.owner.value.trim();
		}
		var vStatus  = els.verificationStatus.value;
		var vExpires = els.verificationExpires.value.trim();
		if ( vStatus !== 'not_verified' || vExpires ) {
			var verification = {};
			Object.keys( state.verificationExtra ).forEach( function ( key ) {
				verification[ key ] = state.verificationExtra[ key ];
			} );
			verification.status = vStatus || 'not_verified';
			if ( vExpires ) {
				verification.expiresAt = vExpires;
			} else {
				delete verification.expiresAt;
			}
			fm.verification = verification;
		}
		if ( els.hidden.checked ) {
			fm.hidden = true;
		}
		if ( els.noindex.checked ) {
			fm.noindex = true;
		}
		if ( ! els.searchable.checked ) {
			fm.searchable = false;
		}
		if ( els.boost.value !== '' && ! isNaN( parseFloat( els.boost.value ) ) ) {
			fm.boost = parseFloat( els.boost.value );
		}
		var aliases = splitList( els.aliases.value );
		if ( aliases.length ) {
			fm.aliases = aliases;
		}
		return fm;
	}

	function fillForm( data ) {
		var fm = data.frontmatter || {};
		state.unknownFrontmatter = extractUnknown( fm );
		state.verificationExtra = {};
		if ( fm.verification && typeof fm.verification === 'object' ) {
			[ 'verifiedAt', 'verifiedBy', 'owner' ].forEach( function ( key ) {
				if ( Object.prototype.hasOwnProperty.call( fm.verification, key ) ) {
					state.verificationExtra[ key ] = fm.verification[ key ];
				}
			} );
		}
		els.title.value       = fm.title || '';
		els.description.value = fm.description || '';
		els.order.value       = ( fm.order === undefined || fm.order === null ) ? '' : String( fm.order );
		els.status.value      = fm.status || 'published';
		ensureOption( els.status, els.status.value );
		els.type.value        = fm.type || '';
		ensureOption( els.type, els.type.value );
		els.tags.value        = joinList( fm.tags );
		els.keywords.value    = joinList( fm.keywords );
		els.audience.value    = joinList( fm.audience );
		els.owner.value       = fm.owner || '';
		var v = ( fm.verification && typeof fm.verification === 'object' ) ? fm.verification : {};
		els.verificationStatus.value  = v.status || 'not_verified';
		els.verificationExpires.value = v.expiresAt || v.expires_at || '';
		els.hidden.checked     = !! fm.hidden;
		els.noindex.checked    = !! fm.noindex;
		els.searchable.checked = fm.searchable === undefined ? true : !! fm.searchable;
		els.boost.value        = ( fm.boost === undefined || fm.boost === null ) ? '' : String( fm.boost );
		els.aliases.value      = Array.isArray( fm.aliases ) ? fm.aliases.join( '\n' ) : '';
		els.content.value      = data.content || '';
		els.message.value      = '';
	}

	/* -----------------------------------------------------------------
	 * Page list
	 * --------------------------------------------------------------- */

	function loadPages() {
		return api( '/editor/pages' ).then( function ( data ) {
			state.pages = Array.isArray( data.pages ) ? data.pages : [];
			renderPageList();
		} ).catch( function ( err ) {
			setStatus( messageOf( err ), true );
		} );
	}

	function renderPageList() {
		var filter = ( els.pageSearch && els.pageSearch.value ) ? els.pageSearch.value.toLowerCase() : '';
		var list   = state.pages.filter( function ( page ) {
			if ( ! filter ) {
				return true;
			}
			return ( ( page.title || '' ) + ' ' + ( page.slug || '' ) ).toLowerCase().indexOf( filter ) !== -1;
		} );

		if ( els.pageCount ) {
			if ( ! state.pages.length ) {
				els.pageCount.textContent = strings.noPages || '';
			} else {
				els.pageCount.textContent = list.length + ' / ' + state.pages.length;
			}
		}

		if ( ! els.pageList ) {
			return;
		}
		els.pageList.textContent = '';

		if ( ! list.length ) {
			var empty = document.createElement( 'li' );
			empty.className = 'nvoos-dh-page-empty';
			empty.textContent = state.pages.length ? ( strings.noMatches || 'No matching pages.' ) : ( strings.noPages || '' );
			els.pageList.appendChild( empty );
			return;
		}

		list.forEach( function ( page ) {
			var li  = document.createElement( 'li' );
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'nvoos-dh-page-item' + ( page.slug === state.slug ? ' is-active' : '' );
			btn.setAttribute( 'data-slug', page.slug );

			var title = document.createElement( 'span' );
			title.className = 'nvoos-dh-page-title';
			title.textContent = page.title || page.slug;

			var meta = document.createElement( 'span' );
			meta.className = 'nvoos-dh-page-meta';
			var metaText = page.slug;
			if ( page.status && page.status !== 'published' ) {
				metaText += ' \u00b7 ' + page.status;
			}
			if ( page.in_manifest === false ) {
				metaText += ' \u00b7 ' + ( strings.unsynced || 'not indexed yet' );
			}
			if ( page.propose && page.remote ) {
				metaText += ' \u00b7 ' + ( strings.remoteBadge || 'GitHub PR' );
			}
			meta.textContent = metaText;

			btn.appendChild( title );
			btn.appendChild( meta );
			btn.addEventListener( 'click', function () {
				openPage( page.slug );
			} );
			li.appendChild( btn );
			els.pageList.appendChild( li );
		} );
	}

	function confirmDiscard() {
		if ( ! state.dirty ) {
			return true;
		}
		return window.confirm( strings.unsavedChanges || 'Discard unsaved changes?' );
	}

	/* -----------------------------------------------------------------
	 * Open / create / save
	 * --------------------------------------------------------------- */

	function openPage( slug, force ) {
		if ( ! force && ! confirmDiscard() ) {
			return Promise.resolve();
		}
		clearStatus();
		setSaveState( strings.loading || '' );
		return api( '/editor/page?slug=' + encodeURIComponent( slug ) ).then( function ( data ) {
			state.slug = data.slug;
			state.relativePath = data.relative_path || '';
			state.remote = data.remote || null;
			state.isNew = false;
			state.dirty = false;
			state.revisions = Array.isArray( data.revisions ) ? data.revisions : [];
			fillForm( data );
			els.slug.value = data.slug;
			setMode();
			renderLint( data.lint );
			renderRevisions();
			hidePreview();
			hidePrResult();
			renderPageList();
			setSaveState( '' );
			clearStatus();
		} ).catch( function ( err ) {
			setSaveState( '' );
			setStatus( messageOf( err ), true );
		} );
	}

	function startNewPage() {
		if ( ! confirmDiscard() ) {
			return;
		}
		state.slug = '';
		state.relativePath = '';
		state.remote = null;
		state.isNew = true;
		state.dirty = false;
		state.revisions = [];
		state.unknownFrontmatter = {};
		state.verificationExtra = {};
		fillForm( {
			content: '',
			frontmatter: { status: 'draft', searchable: true, boost: 1 }
		} );
		els.slug.value = '';
		setMode();
		renderLint( null );
		renderRevisions();
		hidePreview();
		hidePrResult();
		renderPageList();
		clearStatus();
		setSaveState( '' );
		if ( els.title ) {
			els.title.focus();
		}
	}

	function save( mode ) {
		if ( state.busy ) {
			return;
		}
		var slugValue = els.slug.value.trim().replace( /^\/+|\/+$/g, '' );
		var payload = {
			content: els.content.value,
			frontmatter: collectFrontmatter(),
			status: mode === 'draft' ? 'draft' : 'publish',
			message: els.message.value.trim()
		};
		if ( state.isNew ) {
			if ( ! slugValue ) {
				setStatus( strings.slugRequired || 'Enter a slug (file path) for the new page.', true );
				return;
			}
			payload.new_path = /\.md$/i.test( slugValue ) ? slugValue : slugValue + '.md';
		} else {
			payload.slug = state.slug;
		}

		clearStatus();
		setBusy( true );
		setSaveState( strings.saving || 'Saving\u2026' );
		api( '/editor/save', { method: 'POST', body: payload } ).then( function ( data ) {
			state.slug = data.slug;
			state.relativePath = data.relative_path || state.relativePath;
			state.isNew = false;
			state.dirty = false;
			els.slug.value = data.slug;
			els.message.value = '';
			setMode();
			renderLint( data.lint );
			loadPages();
			if ( data.unchanged ) {
				setSaveState( strings.unchanged || 'No changes to save.' );
			} else {
				setSaveState( strings.saved || 'Saved.' );
				refreshRevisions();
			}
			if ( data.rebuild && data.rebuild.job_id ) {
				startRebuildPolling();
			}
		} ).catch( function ( err ) {
			setSaveState( '' );
			setStatus( messageOf( err, strings.saveFailed ), true );
		} ).then( function () {
			setBusy( false );
		} );
	}

	/* -----------------------------------------------------------------
	 * GitHub PR authoring (remote pages)
	 * --------------------------------------------------------------- */

	function hidePrResult() {
		if ( ! els.prResult ) {
			return;
		}
		els.prResult.hidden = true;
		var p = els.prResult.querySelector( 'p' );
		if ( p ) {
			p.textContent = '';
		}
	}

	function showPrResult( data ) {
		if ( ! els.prResult ) {
			return;
		}
		var p = els.prResult.querySelector( 'p' );
		if ( ! p ) {
			return;
		}
		p.textContent = '';
		var detail = formatTemplate( strings.prOpenedDetail || '', {
			1: data.pr_number || '',
			2: data.branch || ''
		} );
		p.appendChild( document.createTextNode( ( strings.proposed || 'Pull request opened.' ) + ' ' + detail + ' ' ) );
		if ( data.pr_url && /^https?:\/\//i.test( data.pr_url ) ) {
			var link = document.createElement( 'a' );
			link.href = data.pr_url;
			link.target = '_blank';
			link.rel = 'noopener noreferrer';
			link.textContent = strings.prView || 'View pull request';
			p.appendChild( link );
		}
		els.prResult.hidden = false;
	}

	function proposeChange() {
		if ( state.busy || ! state.remote ) {
			return;
		}
		var confirmText = formatTemplate( strings.proposeConfirm || 'Open a pull request on %1$s/%2$s?', {
			1: state.remote.owner,
			2: state.remote.repo
		} );
		if ( ! window.confirm( confirmText ) ) {
			return;
		}
		var payload = {
			slug: state.slug,
			content: els.content.value,
			frontmatter: collectFrontmatter(),
			message: els.message.value.trim(),
			confirm: true
		};
		clearStatus();
		hidePrResult();
		setBusy( true );
		setSaveState( strings.proposing || 'Opening pull request\u2026' );
		api( '/editor/propose', { method: 'POST', body: payload } ).then( function ( data ) {
			state.dirty = false;
			els.message.value = '';
			setSaveState( strings.proposed || 'Pull request opened.' );
			renderLint( data.lint );
			showPrResult( data );
		} ).catch( function ( err ) {
			setSaveState( '' );
			setStatus( messageOf( err, strings.proposeFailed ), true );
		} ).then( function () {
			setBusy( false );
		} );
	}

	/* -----------------------------------------------------------------
	 * Lint rendering
	 * --------------------------------------------------------------- */

	function renderLint( lint ) {
		if ( ! els.lint ) {
			return;
		}
		els.lint.textContent = '';
		if ( ! lint ) {
			return;
		}
		if ( ! Array.isArray( lint.items ) || ! lint.items.length ) {
			var ok = document.createElement( 'p' );
			ok.className = 'nvoos-dh-lint-ok';
			ok.textContent = strings.noLint || 'No content issues found.';
			els.lint.appendChild( ok );
			return;
		}
		var counts  = lint.counts || {};
		var summary = document.createElement( 'p' );
		summary.className = 'nvoos-dh-lint-summary';
		summary.textContent = ( strings.errors || 'Errors' ) + ': ' + ( counts.errors || 0 ) + ' \u00b7 ' + ( strings.warnings || 'Warnings' ) + ': ' + ( counts.warnings || 0 );
		els.lint.appendChild( summary );

		var ul = document.createElement( 'ul' );
		ul.className = 'nvoos-dh-lint-list';
		lint.items.forEach( function ( item ) {
			var li    = document.createElement( 'li' );
			li.className = 'nvoos-dh-lint-item ' + ( item.level === 'error' ? 'nvoos-dh-lint-error' : 'nvoos-dh-lint-warning' );
			var badge = document.createElement( 'span' );
			badge.className = 'nvoos-dh-lint-badge';
			badge.textContent = item.level === 'error' ? ( strings.errors || 'Errors' ) : ( strings.warnings || 'Warnings' );
			li.appendChild( badge );
			li.appendChild( document.createTextNode( ' ' + ( item.message || item.code || '' ) + ' (' + ( item.code || '' ) + ')' ) );
			ul.appendChild( li );
		} );
		els.lint.appendChild( ul );
	}

	/* -----------------------------------------------------------------
	 * Preview + live lint
	 * --------------------------------------------------------------- */

	function requestPreview() {
		var requestId = ++state.previewRequest;
		var payload = {
			content: els.content.value,
			frontmatter: collectFrontmatter(),
			slug: state.slug || '',
			relative_path: state.relativePath || ''
		};
		if ( ! state.slug && els.slug.value.trim() ) {
			var raw = els.slug.value.trim().replace( /^\/+|\/+$/g, '' );
			payload.relative_path = /\.md$/i.test( raw ) ? raw : raw + '.md';
		}
		return api( '/editor/preview', { method: 'POST', body: payload } ).then( function ( data ) {
			if ( requestId !== state.previewRequest ) {
				return;
			}
			renderLint( data.lint );
			if ( els.preview && ! els.preview.hidden && els.previewBody ) {
				// Server-sanitized HTML (wp_kses allowlist) — trusted boundary.
				els.previewBody.innerHTML = data.html || '';
			}
		} ).catch( function ( err ) {
			if ( requestId !== state.previewRequest ) {
				return;
			}
			setSaveState( '' );
			setStatus( messageOf( err, strings.previewFailed ), true );
		} );
	}

	function schedulePreview() {
		window.clearTimeout( state.lintTimer );
		state.lintTimer = window.setTimeout( function () {
			if ( els.preview && ! els.preview.hidden ) {
				setSaveState( strings.previewing || 'Rendering preview\u2026' );
				requestPreview().then( function () {
					setSaveState( '' );
				} );
			} else {
				requestPreview();
			}
		}, 800 );
	}

	function togglePreview() {
		if ( ! els.preview || ! els.previewToggle ) {
			return;
		}
		var open = els.preview.hidden;
		els.preview.hidden = ! open;
		els.previewToggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		if ( open ) {
			setSaveState( strings.previewing || 'Rendering preview\u2026' );
			requestPreview().then( function () {
				setSaveState( '' );
			} );
		}
	}

	function hidePreview() {
		if ( els.preview ) {
			els.preview.hidden = true;
		}
		if ( els.previewToggle ) {
			els.previewToggle.setAttribute( 'aria-expanded', 'false' );
		}
		if ( els.previewBody ) {
			els.previewBody.innerHTML = '';
		}
	}

	/* -----------------------------------------------------------------
	 * Revisions, diff, restore
	 * --------------------------------------------------------------- */

	function formatDate( iso ) {
		var date = new Date( iso );
		if ( isNaN( date.getTime() ) ) {
			return String( iso || '' );
		}
		return date.toLocaleString();
	}

	function refreshRevisions() {
		if ( ! state.slug ) {
			return Promise.resolve();
		}
		return api( '/editor/revisions?slug=' + encodeURIComponent( state.slug ) ).then( function ( data ) {
			state.revisions = Array.isArray( data.revisions ) ? data.revisions : [];
			renderRevisions();
		} ).catch( function () {
			/* Keep the previous list on transient failures. */
		} );
	}

	function renderRevisions() {
		if ( ! els.revisionList ) {
			return;
		}
		els.revisionList.textContent = '';
		if ( els.revisionsEmpty ) {
			els.revisionsEmpty.hidden = state.revisions.length > 0;
		}
		if ( els.diff ) {
			els.diff.hidden = true;
		}
		if ( ! state.revisions.length ) {
			return;
		}

		state.revisions.forEach( function ( rev ) {
			var li    = document.createElement( 'li' );
			li.className = 'nvoos-dh-revision-item';
			var meta  = document.createElement( 'span' );
			meta.className = 'nvoos-dh-revision-meta';
			var when   = rev.created_at ? formatDate( rev.created_at ) : '';
			var author = rev.author_name || '#' + ( rev.user_id || 0 );
			var message = rev.message ? ( strings.revisionMeta || '%1$s \u2014 %2$s' ).replace( '%1$s', author ).replace( '%2$s', rev.message ) : author;
			meta.textContent = when + ' \u00b7 ' + message + ' \u00b7 ' + ( rev.bytes || 0 ) + ' B';
			li.appendChild( meta );

			var actions = document.createElement( 'span' );
			actions.className = 'nvoos-dh-revision-actions';

			var diffBtn = document.createElement( 'button' );
			diffBtn.type = 'button';
			diffBtn.className = 'button button-small';
			diffBtn.textContent = strings.viewDiff || 'View changes';
			diffBtn.addEventListener( 'click', function () {
				loadDiff( rev );
			} );
			actions.appendChild( diffBtn );

			var restoreBtn = document.createElement( 'button' );
			restoreBtn.type = 'button';
			restoreBtn.className = 'button button-small nvoos-dh-restore-btn';
			restoreBtn.textContent = strings.restoreAction || 'Restore';
			restoreBtn.addEventListener( 'click', function () {
				restoreRevision( rev );
			} );
			actions.appendChild( restoreBtn );

			li.appendChild( actions );
			els.revisionList.appendChild( li );
		} );
	}

	function loadDiff( rev ) {
		if ( ! state.slug ) {
			return;
		}
		var url = '/editor/diff?slug=' + encodeURIComponent( state.slug ) + '&from=' + encodeURIComponent( rev.id ) + '&to=current';
		api( url ).then( function ( data ) {
			renderDiff( rev, data );
		} ).catch( function ( err ) {
			setStatus( messageOf( err ), true );
		} );
	}

	function renderDiff( rev, data ) {
		if ( ! els.diff || ! els.diffBody ) {
			return;
		}
		if ( els.diffTitle ) {
			var template = strings.diffTitle || 'Changes: %1$s \u2192 %2$s';
			els.diffTitle.textContent = template.replace( '%1$s', rev.id ).replace( '%2$s', strings.currentLabel || 'Current content' );
		}
		els.diffBody.textContent = '';
		var changes = Array.isArray( data.changes ) ? data.changes : [];
		if ( ! changes.length ) {
			els.diffBody.textContent = strings.noChanges || 'No differences.';
		} else {
			changes.forEach( function ( change ) {
				var span   = document.createElement( 'span' );
				var prefix = change.type === 'added' ? '+ ' : ( change.type === 'removed' ? '- ' : '  ' );
				span.className = 'nvoos-dh-diff-line nvoos-dh-diff-' + change.type;
				span.textContent = prefix + ( change.line === undefined ? '' : change.line ) + '\n';
				els.diffBody.appendChild( span );
			} );
			if ( data.truncated ) {
				els.diffBody.appendChild( document.createTextNode( '\u2026 ' + ( strings.diffTruncated || 'Diff truncated.' ) ) );
			}
		}
		els.diff.hidden = false;
		if ( els.diff.scrollIntoView ) {
			els.diff.scrollIntoView( { block: 'nearest' } );
		}
	}

	function restoreRevision( rev ) {
		if ( state.busy || state.isNew ) {
			return;
		}
		if ( ! window.confirm( strings.restoreConfirm || 'Restore this revision?' ) ) {
			return;
		}
		clearStatus();
		setBusy( true );
		setSaveState( strings.restoring || 'Restoring\u2026' );
		api( '/editor/restore', { method: 'POST', body: { slug: state.slug, id: rev.id } } ).then( function ( data ) {
			return openPage( data.slug || state.slug, true ).then( function () {
				setSaveState( strings.restored || 'Revision restored.' );
				if ( data.rebuild && data.rebuild.job_id ) {
					startRebuildPolling();
				}
			} );
		} ).catch( function ( err ) {
			setSaveState( '' );
			setStatus( messageOf( err ), true );
		} ).then( function () {
			setBusy( false );
		} );
	}

	/* -----------------------------------------------------------------
	 * Rename
	 * --------------------------------------------------------------- */

	function renamePage() {
		if ( state.busy || state.isNew ) {
			return;
		}
		var newSlug = els.newSlug.value.trim().replace( /^\/+|\/+$/g, '' );
		if ( ! newSlug ) {
			setStatus( strings.newSlugRequired || 'Enter a new slug first.', true );
			return;
		}
		if ( ! window.confirm( strings.renameConfirm || 'Rename this page?' ) ) {
			return;
		}
		clearStatus();
		setBusy( true );
		setSaveState( strings.renaming || 'Renaming\u2026' );
		api( '/editor/rename', { method: 'POST', body: { slug: state.slug, new_slug: newSlug } } ).then( function ( data ) {
			state.slug = data.new_slug;
			state.relativePath = data.relative_path || state.relativePath;
			els.newSlug.value = '';
			return openPage( data.new_slug, true ).then( function () {
				loadPages();
				setSaveState( strings.renamed || 'Page renamed.' );
				if ( data.rebuild && data.rebuild.job_id ) {
					startRebuildPolling();
				}
			} );
		} ).catch( function ( err ) {
			setSaveState( '' );
			setStatus( messageOf( err ), true );
		} ).then( function () {
			setBusy( false );
		} );
	}

	/* -----------------------------------------------------------------
	 * Media insert (core media library modal)
	 * --------------------------------------------------------------- */

	function insertMedia() {
		if ( ! cfg.canUpload || ! window.wp || ! window.wp.media ) {
			setStatus( strings.mediaUnavailable || 'The media library is not available.', true );
			return;
		}
		var frame = window.wp.media( {
			title: strings.mediaTitle || 'Insert docs image',
			library: { type: 'image' },
			button: { text: strings.insertImage || 'Insert image' },
			multiple: false
		} );
		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			if ( ! attachment || ! attachment.url ) {
				return;
			}
			var alt     = String( attachment.alt || attachment.title || '' ).replace( /[\[\]]/g, '' ).trim();
			var snippet = '![' + alt + '](' + attachment.url + ')';
			var input   = els.content;
			var start   = input.selectionStart || 0;
			var end     = input.selectionEnd || 0;
			var value   = input.value;
			input.value = value.substring( 0, start ) + snippet + value.substring( end );
			input.selectionStart = start + snippet.length;
			input.selectionEnd   = start + snippet.length;
			input.focus();
			markDirty();
			schedulePreview();
		} );
		frame.open();
	}

	/* -----------------------------------------------------------------
	 * Rebuild status polling (after save / rename / restore)
	 * --------------------------------------------------------------- */

	function stopRebuildPolling() {
		if ( state.pollTimer ) {
			window.clearInterval( state.pollTimer );
			state.pollTimer = null;
		}
	}

	function startRebuildPolling() {
		if ( ! els.rebuildStatus ) {
			return;
		}
		stopRebuildPolling();
		state.pollAttempts = 0;
		els.rebuildStatus.textContent = strings.rebuildQueued || 'Rebuild queued';
		state.pollTimer = window.setInterval( function () {
			state.pollAttempts += 1;
			if ( state.pollAttempts > 20 ) {
				stopRebuildPolling();
				return;
			}
			api( '/rebuild/status' ).then( function ( data ) {
				if ( data.is_running ) {
					els.rebuildStatus.textContent = ( strings.rebuildRunning || 'Building documentation\u2026' ) +
						' ' + ( data.phase || '' ) + ' (' + ( data.percentage || 0 ) + '%)';
				} else if ( data.finished_at ) {
					stopRebuildPolling();
					if ( data.last_error ) {
						els.rebuildStatus.textContent = ( strings.rebuildFailed || 'Rebuild failed.' ) + ' ' + data.last_error;
					} else {
						els.rebuildStatus.textContent = strings.rebuildDone || 'Published. Rebuild complete.';
					}
				} else {
					els.rebuildStatus.textContent = strings.rebuildQueued || 'Rebuild queued';
				}
			} ).catch( function ( err ) {
				stopRebuildPolling();
				if ( ! err || ( err.status !== 401 && err.status !== 403 ) ) {
					els.rebuildStatus.textContent = strings.rebuildFailed || 'Rebuild failed.';
				}
			} );
		}, 1500 );
	}

	/* -----------------------------------------------------------------
	 * Wiring
	 * --------------------------------------------------------------- */

	function markDirty() {
		state.dirty = true;
		setSaveState( '' );
	}

	function bindEvents() {
		if ( els.pageSearch ) {
			els.pageSearch.addEventListener( 'input', renderPageList );
		}
		if ( els.newPage ) {
			els.newPage.addEventListener( 'click', startNewPage );
		}
		if ( els.savePublish ) {
			els.savePublish.addEventListener( 'click', function () {
				save( 'publish' );
			} );
		}
		if ( els.saveDraft ) {
			els.saveDraft.addEventListener( 'click', function () {
				save( 'draft' );
			} );
		}
		if ( els.previewToggle ) {
			els.previewToggle.addEventListener( 'click', togglePreview );
		}
		if ( els.insertMedia ) {
			els.insertMedia.addEventListener( 'click', insertMedia );
		}
		if ( els.propose ) {
			els.propose.addEventListener( 'click', proposeChange );
		}
		if ( els.rename ) {
			els.rename.addEventListener( 'click', renamePage );
		}
		if ( els.form ) {
			els.form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
			} );
			els.form.addEventListener( 'input', function () {
				markDirty();
				schedulePreview();
			} );
			els.form.addEventListener( 'change', function () {
				markDirty();
				schedulePreview();
			} );
		}
		window.addEventListener( 'beforeunload', function ( event ) {
			if ( state.dirty ) {
				event.preventDefault();
				event.returnValue = '';
			}
		} );
	}

	function init() {
		state.isNew = true;
		setMode();
		bindEvents();
		renderLint( null );
		renderRevisions();
		loadPages().then( function () {
			var initial = root.getAttribute( 'data-initial-slug' ) || '';
			if ( initial ) {
				openPage( initial, true );
			}
		} );
	}

	init();
} )();
