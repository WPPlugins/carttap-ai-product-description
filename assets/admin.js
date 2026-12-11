/**
 * CartTap AI Writer – admin script (vanilla JS, no dependencies).
 *
 * Two independent modules share this file:
 *
 *  1. Product editor panel  – config: window.carttapAdmin (CartTap_Metabox)
 *  2. Settings page         – config: window.carttapSettings (CartTap_Settings)
 *
 * Each module initialises only when its own DOM and config are present.
 * API keys are never read, stored, printed or sent from the browser.
 */
( function () {
	'use strict';

	/* ------------------------------------------------------------------
	 * Constants
	 * ---------------------------------------------------------------- */

	const GENERATE_TIMEOUT_MS = 120000;
	const TEST_TIMEOUT_MS = 45000;
	const NOTICE_TIMEOUT_MS = 6000;
	const MAX_SANITIZE_DEPTH = 12;
	const MAX_ERROR_LENGTH = 500;

	// Fallback strings, used only if the localized i18n object lacks a key.
	const FALLBACK_TEXT = {
		generating: 'Generating content…',
		generated: 'Content generated. Review it below before inserting.',
		genericError: 'Something went wrong. Please try again.',
		networkError: 'The request failed. Check your connection and try again.',
		missingTitle: 'Please add a product title before generating content.',
		missingTone: 'Please choose a writing tone.',
		highlightsTooLong: 'Keywords & highlights are too long.',
		confirmReplaceFull: 'The full description already has content. Replace it with the generated description?',
		confirmReplaceShort: 'The short description already has content. Replace it with the generated short description?',
		confirmAppendBullets: 'The description already has content. Append the SEO bullets to the end of it?',
		insertedFull: 'Full description inserted. Remember to save the product.',
		insertedShort: 'Short description inserted. Remember to save the product.',
		insertedBullets: 'SEO bullets inserted. Remember to save the product.',
		editorUnavailable: 'The editor field could not be found on this screen.',
		testing: 'Testing connection…',
		testSuccess: 'Connection successful.',
		testFailed: 'Connection test failed.'
	};

	// Safe-HTML allowlist for provider output. No attributes are ever copied.
	const ALLOWED_TAGS = new Set( [ 'p', 'br', 'strong', 'b', 'em', 'i', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote' ] );
	const DROPPED_TAGS = new Set( [
		'script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math',
		'form', 'input', 'textarea', 'select', 'button', 'link', 'meta', 'title', 'head',
		'img', 'video', 'audio', 'canvas'
	] );
	const BLOCK_TAGS = new Set( [ 'p', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote' ] );

	/* ------------------------------------------------------------------
	 * Generic helpers
	 * ---------------------------------------------------------------- */

	function byId( id ) {
		return document.getElementById( id );
	}

	function isObject( value ) {
		return value !== null && typeof value === 'object' && ! Array.isArray( value );
	}

	function asString( value ) {
		return typeof value === 'string' ? value : '';
	}

	function createTranslator( i18n ) {
		const strings = isObject( i18n ) ? i18n : {};
		return function ( key ) {
			const value = strings[ key ];
			return typeof value === 'string' && value !== '' ? value : ( FALLBACK_TEXT[ key ] || '' );
		};
	}

	function setHidden( element, hidden ) {
		if ( ! element ) {
			return;
		}
		element.hidden = hidden;
		element.style.display = hidden ? 'none' : '';
	}

	function clearNode( node ) {
		while ( node && node.firstChild ) {
			node.removeChild( node.firstChild );
		}
	}

	function characterCount( text ) {
		return Array.from( text ).length;
	}

	/**
	 * Announce a message to assistive tech. Uses wp.a11y.speak when available,
	 * otherwise falls back to the panel's #carttap-status live region.
	 */
	function announce( message, priority ) {
		if ( ! message ) {
			return;
		}

		if ( window.wp && window.wp.a11y && typeof window.wp.a11y.speak === 'function' ) {
			window.wp.a11y.speak( message, priority || 'polite' );
			return;
		}

		const status = byId( 'carttap-status' );
		if ( status ) {
			status.textContent = '';
			window.setTimeout( function () {
				status.textContent = message;
			}, 50 );
		}
	}

	/* ------------------------------------------------------------------
	 * AJAX
	 * ---------------------------------------------------------------- */

	function extractError( data ) {
		let code = '';
		let message = '';

		if ( Array.isArray( data ) && data.length && isObject( data[ 0 ] ) ) {
			code = asString( data[ 0 ].code );
			message = asString( data[ 0 ].message );
		} else if ( isObject( data ) ) {
			code = asString( data.code );
			message = asString( data.message );
		} else if ( typeof data === 'string' ) {
			message = data;
		}

		return { code: code, message: message.slice( 0, MAX_ERROR_LENGTH ) };
	}

	/**
	 * POST to admin-ajax.php. Never rejects; always resolves to one of:
	 *   { kind: 'success', data }
	 *   { kind: 'error', code, message }   (server returned success:false)
	 *   { kind: 'malformed' }              (not the expected JSON envelope)
	 *   { kind: 'network' }                (offline, aborted or timed out)
	 */
	function postAjax( url, params, timeoutMs ) {
		const controller = typeof AbortController === 'function' ? new AbortController() : null;
		const timer = controller ? window.setTimeout( function () {
			controller.abort();
		}, timeoutMs ) : null;

		const body = new URLSearchParams();
		Object.keys( params ).forEach( function ( key ) {
			body.append( key, params[ key ] );
		} );

		const options = {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		};
		if ( controller ) {
			options.signal = controller.signal;
		}

		return window.fetch( url, options )
			.then( function ( response ) {
				return response.text();
			} )
			.then( function ( text ) {
				let json;
				try {
					json = JSON.parse( text );
				} catch ( e ) {
					return { kind: 'malformed' };
				}

				if ( ! isObject( json ) || typeof json.success !== 'boolean' ) {
					return { kind: 'malformed' };
				}

				if ( json.success ) {
					return { kind: 'success', data: json.data };
				}

				const error = extractError( json.data );
				return { kind: 'error', code: error.code, message: error.message };
			} )
			.catch( function () {
				return { kind: 'network' };
			} )
			.then( function ( outcome ) {
				if ( timer ) {
					window.clearTimeout( timer );
				}
				return outcome;
			} );
	}

	/* ------------------------------------------------------------------
	 * Safe rendering of untrusted provider HTML
	 *
	 * Strategy: parse with DOMParser (inert document: no script execution,
	 * no resource loading), then rebuild a fresh DOM using createElement /
	 * createTextNode for allowlisted tags only. No attributes are copied.
	 * The same fragment drives both the preview and the HTML we insert
	 * into the editor (via our own serializer), so what the user previews
	 * is what gets inserted. innerHTML is never written.
	 * ---------------------------------------------------------------- */

	function plainTextToFragment( text ) {
		const fragment = document.createDocumentFragment();

		text.replace( /\r\n?/g, '\n' ).split( /\n{2,}/ ).forEach( function ( block ) {
			const trimmed = block.trim();
			if ( ! trimmed ) {
				return;
			}
			const paragraph = document.createElement( 'p' );
			trimmed.split( '\n' ).forEach( function ( line, index ) {
				if ( index > 0 ) {
					paragraph.appendChild( document.createElement( 'br' ) );
				}
				paragraph.appendChild( document.createTextNode( line.trim() ) );
			} );
			fragment.appendChild( paragraph );
		} );

		return fragment;
	}

	function copySafe( source, target, depth ) {
		const children = source.childNodes;

		for ( let i = 0; i < children.length; i++ ) {
			const child = children[ i ];

			if ( child.nodeType === 3 ) {
				const value = child.nodeValue || '';
				const parentTag = target.localName || '';
				const skipWhitespace = ! /\S/.test( value ) && ( target.nodeType === 11 || parentTag === 'ul' || parentTag === 'ol' );
				if ( ! skipWhitespace ) {
					target.appendChild( document.createTextNode( value ) );
				}
				continue;
			}

			if ( child.nodeType !== 1 ) {
				continue; // Comments, processing instructions, etc.
			}

			const tag = child.localName;

			if ( DROPPED_TAGS.has( tag ) ) {
				continue;
			}

			if ( depth >= MAX_SANITIZE_DEPTH ) {
				target.appendChild( document.createTextNode( child.textContent || '' ) );
				continue;
			}

			if ( ALLOWED_TAGS.has( tag ) ) {
				const element = document.createElement( tag );
				target.appendChild( element );
				if ( tag !== 'br' ) {
					copySafe( child, element, depth + 1 );
				}
			} else {
				copySafe( child, target, depth + 1 ); // Unwrap unknown tags, keep their text.
			}
		}
	}

	function toSafeFragment( input ) {
		const source = asString( input );

		if ( ! /<\/?[a-z][\s\S]*?>/i.test( source ) ) {
			return plainTextToFragment( source );
		}

		const doc = new DOMParser().parseFromString( source, 'text/html' );
		const fragment = document.createDocumentFragment();
		copySafe( doc.body, fragment, 0 );
		return fragment;
	}

	function escapeHtml( text ) {
		return text
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' );
	}

	function serializeNode( node ) {
		if ( node.nodeType === 3 ) {
			return escapeHtml( node.nodeValue || '' );
		}

		if ( node.nodeType === 11 ) {
			return serializeChildren( node );
		}

		if ( node.nodeType !== 1 ) {
			return '';
		}

		const tag = node.localName;

		if ( tag === 'br' ) {
			return '<br>';
		}

		const inner = serializeChildren( node );

		if ( tag === 'ul' || tag === 'ol' ) {
			return '<' + tag + '>\n' + inner + '</' + tag + '>\n\n';
		}

		if ( tag === 'li' ) {
			return '<li>' + inner + '</li>\n';
		}

		if ( BLOCK_TAGS.has( tag ) ) {
			return '<' + tag + '>' + inner + '</' + tag + '>\n\n';
		}

		return '<' + tag + '>' + inner + '</' + tag + '>';
	}

	function serializeChildren( node ) {
		let output = '';
		for ( let i = 0; i < node.childNodes.length; i++ ) {
			output += serializeNode( node.childNodes[ i ] );
		}
		return output;
	}

	function serializeFragment( fragment ) {
		return serializeChildren( fragment ).trim();
	}

	function fragmentHasText( fragment ) {
		return /\S/.test( fragment.textContent || '' );
	}

	/* ------------------------------------------------------------------
	 * Classic editor access (TinyMCE + textarea)
	 * ---------------------------------------------------------------- */

	/**
	 * Resolve how to read/write a classic editor field.
	 * TinyMCE is used only when it is initialised AND its Visual tab is
	 * active; otherwise the plain textarea (Text tab / no TinyMCE) is used.
	 */
	function getEditorBinding( editorId ) {
		const textarea = byId( editorId );
		const mce = window.tinymce && typeof window.tinymce.get === 'function'
			? window.tinymce.get( editorId )
			: null;
		const mceActive = !! ( mce && mce.initialized && typeof mce.isHidden === 'function' && ! mce.isHidden() );

		if ( ! textarea && ! mceActive ) {
			return null;
		}

		return { textarea: textarea, mce: mceActive ? mce : null };
	}

	function readEditor( binding ) {
		if ( binding.mce ) {
			return binding.mce.getContent();
		}
		return binding.textarea ? binding.textarea.value : '';
	}

	function hasMeaningfulContent( html ) {
		if ( ! html ) {
			return false;
		}

		if ( /<(img|iframe|video|audio|embed|object)\b/i.test( html ) ) {
			return true;
		}

		const doc = new DOMParser().parseFromString( html, 'text/html' );
		const text = ( doc.body.textContent || '' ).replace( /\u00a0/g, ' ' ).trim();
		return text !== '';
	}

	function dispatchFieldEvents( element ) {
		[ 'input', 'change' ].forEach( function ( type ) {
			element.dispatchEvent( new Event( type, { bubbles: true } ) );
		} );
	}

	function writeEditor( binding, html ) {
		if ( binding.mce ) {
			const editor = binding.mce;
			const apply = function () {
				editor.setContent( html );
			};

			if ( editor.undoManager && typeof editor.undoManager.transact === 'function' ) {
				editor.undoManager.transact( apply ); // One undo step for the user.
			} else {
				apply();
			}

			if ( typeof editor.save === 'function' ) {
				editor.save(); // Sync TinyMCE content back to the textarea.
			}
			if ( typeof editor.setDirty === 'function' ) {
				editor.setDirty( true ); // Keeps WordPress's "unsaved changes" warning accurate.
			}
		} else if ( binding.textarea ) {
			binding.textarea.value = html;
		}

		if ( binding.textarea ) {
			dispatchFieldEvents( binding.textarea );
		}
	}

	/* ------------------------------------------------------------------
	 * Module 1: Product editor panel
	 * ---------------------------------------------------------------- */

	function initProductEditor() {
		const config = window.carttapAdmin;
		const root = byId( 'carttap-ai-writer-app' );

		if ( ! root || ! isObject( config ) ) {
			return;
		}

		const t = createTranslator( config.i18n );
		const editorConfig = isObject( config.editor ) ? config.editor : {};
		const maxHighlights = parseInt( config.maxHighlights, 10 ) || 1500;
		const canGenerate = config.hasApiKey !== false;

		const el = {
			title: byId( 'carttap-product-title' ),
			highlights: byId( 'carttap-highlights' ),
			counter: byId( 'carttap-highlights-count' ),
			tone: byId( 'carttap-tone' ),
			generate: byId( 'carttap-generate' ),
			spinner: byId( 'carttap-spinner' ),
			error: byId( 'carttap-error' ),
			results: byId( 'carttap-results' ),
			full: byId( 'carttap-result-full' ),
			short: byId( 'carttap-result-short' ),
			bullets: byId( 'carttap-result-bullets' )
		};

		const titleInput = document.querySelector( asString( editorConfig.titleSelector ) || '#title' );

		const state = {
			busy: false,
			restoreFocus: false,
			result: null,
			titleEdited: false
		};

		let noticeElement = null;
		let noticeTimer = null;

		/* ---- Title ---- */

		function getCurrentTitle() {
			if ( el.title ) {
				return el.title.value.trim();
			}
			if ( titleInput ) {
				return titleInput.value.trim();
			}
			return asString( config.productTitle ).trim();
		}

		// Mirror WooCommerce's #title into the CartTap field until the user edits it manually.
		function renderTitle() {
			if ( ! el.title || state.titleEdited ) {
				return;
			}
			if ( titleInput ) {
				el.title.value = titleInput.value;
			}
		}

		/* ---- Counter ---- */

		function renderCounter() {
			if ( el.highlights && el.counter ) {
				el.counter.textContent = characterCount( el.highlights.value ) + ' / ' + maxHighlights;
			}
		}

		/* ---- Messages ---- */

		function clearError() {
			if ( el.error ) {
				clearNode( el.error );
				setHidden( el.error, true );
			}
		}

		function showError( message ) {
			const text = message || t( 'genericError' );

			if ( ! el.error ) {
				announce( text, 'assertive' );
				return;
			}

			clearNode( el.error );
			const paragraph = document.createElement( 'p' );
			paragraph.textContent = text;
			el.error.appendChild( paragraph );
			setHidden( el.error, false ); // role="alert" announces this.
		}

		function removeNotice() {
			if ( noticeTimer ) {
				window.clearTimeout( noticeTimer );
				noticeTimer = null;
			}
			if ( noticeElement && noticeElement.parentNode ) {
				noticeElement.parentNode.removeChild( noticeElement );
			}
			noticeElement = null;
		}

		function showNotice( message ) {
			removeNotice();

			noticeElement = document.createElement( 'div' );
			noticeElement.className = 'notice notice-success inline carttap-notice';
			const paragraph = document.createElement( 'p' );
			paragraph.textContent = message;
			noticeElement.appendChild( paragraph );

			( el.results || root ).appendChild( noticeElement );
			noticeTimer = window.setTimeout( removeNotice, NOTICE_TIMEOUT_MS );

			announce( message, 'polite' );
		}

		/* ---- Busy state ---- */

		function setInsertEnabled( enabled ) {
			root.querySelectorAll( '[data-carttap-insert]' ).forEach( function ( button ) {
				button.disabled = ! enabled;
			} );
		}

		function setBusy( busy ) {
			state.busy = busy;
			root.classList.toggle( 'is-busy', busy );

			if ( el.spinner ) {
				el.spinner.classList.toggle( 'is-active', busy );
			}

			if ( el.generate ) {
				const button = el.generate;

				if ( busy ) {
					state.restoreFocus = document.activeElement === button;
					if ( ! button.hasAttribute( 'data-carttap-label' ) ) {
						button.setAttribute( 'data-carttap-label', button.textContent );
					}
					button.textContent = t( 'generating' );
					button.disabled = true;
					button.setAttribute( 'aria-busy', 'true' );
				} else {
					const label = button.getAttribute( 'data-carttap-label' );
					if ( label !== null ) {
						button.textContent = label;
					}
					button.disabled = ! canGenerate;
					button.setAttribute( 'aria-busy', 'false' );
					if ( state.restoreFocus && canGenerate ) {
						button.focus();
					}
					state.restoreFocus = false;
				}
			}

			setInsertEnabled( ! busy && !! state.result );

			if ( busy ) {
				announce( t( 'generating' ), 'polite' );
			}
		}

		/* ---- Generation ---- */

		function validateResult( data ) {
			if ( ! isObject( data ) || ! Array.isArray( data.seo_bullets ) ) {
				return null;
			}

			const fullFragment = toSafeFragment( data.full_description );
			const shortFragment = toSafeFragment( data.short_description );

			if ( ! fragmentHasText( fullFragment ) || ! fragmentHasText( shortFragment ) ) {
				return null;
			}

			const bullets = data.seo_bullets
				.filter( function ( item ) {
					return typeof item === 'string' && item.trim() !== '';
				} )
				.map( function ( item ) {
					return item.trim();
				} )
				.slice( 0, 3 );

			if ( bullets.length !== 3 ) {
				return null;
			}

			const list = document.createElement( 'ul' );
			bullets.forEach( function ( bullet ) {
				const item = document.createElement( 'li' );
				item.textContent = bullet;
				list.appendChild( item );
			} );

			return {
				fullFragment: fullFragment,
				shortFragment: shortFragment,
				fullHtml: serializeFragment( fullFragment ),
				shortHtml: serializeFragment( shortFragment ),
				bullets: bullets,
				bulletsHtml: serializeNode( list ).trim()
			};
		}

		function renderFragmentInto( container, fragment ) {
			if ( ! container ) {
				return;
			}
			clearNode( container );
			container.appendChild( fragment.cloneNode( true ) );
		}

		function renderResult( result ) {
			renderFragmentInto( el.full, result.fullFragment );
			renderFragmentInto( el.short, result.shortFragment );

			if ( el.bullets ) {
				clearNode( el.bullets );
				result.bullets.forEach( function ( bullet ) {
					const item = document.createElement( 'li' );
					item.textContent = bullet; // textContent only.
					el.bullets.appendChild( item );
				} );
			}

			setHidden( el.results, false );

			if ( el.results && typeof el.results.scrollIntoView === 'function' ) {
				const reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
				el.results.scrollIntoView( { behavior: reduceMotion ? 'auto' : 'smooth', block: 'nearest' } );
			}
		}

		function handleOutcome( outcome ) {
			if ( outcome.kind === 'success' ) {
				const result = validateResult( outcome.data );
				if ( ! result ) {
					showError( t( 'genericError' ) );
					return;
				}
				state.result = result;
				renderResult( result );
				announce( t( 'generated' ), 'polite' );
				return;
			}

			if ( outcome.kind === 'error' ) {
				showError( outcome.message || t( 'genericError' ) );
				return;
			}

			if ( outcome.kind === 'network' ) {
				showError( t( 'networkError' ) );
				return;
			}

			showError( t( 'genericError' ) ); // Malformed response.
		}

		function onGenerate() {
			if ( state.busy || ! canGenerate ) {
				return;
			}

			clearError();
			removeNotice();

			const title = getCurrentTitle();
			if ( ! title ) {
				showError( t( 'missingTitle' ) );
				if ( el.title && typeof el.title.focus === 'function' ) {
					el.title.focus();
				}
				return;
			}

			const productId = parseInt( config.productId || root.getAttribute( 'data-product-id' ), 10 );
			const ajaxUrl = asString( config.ajaxUrl ) || asString( window.ajaxurl );
			const nonce = asString( config.nonce );

			if ( ! productId || ! ajaxUrl || ! nonce ) {
				showError( t( 'genericError' ) );
				return;
			}

			const highlights = el.highlights ? el.highlights.value.trim() : '';
			if ( characterCount( highlights ) > maxHighlights ) {
				showError( t( 'highlightsTooLong' ) );
				if ( el.highlights ) {
					el.highlights.focus();
				}
				return;
			}

			const tone = el.tone ? el.tone.value : '';
			if ( ! tone ) {
				showError( t( 'missingTone' ) );
				return;
			}

			setBusy( true );

			postAjax(
				ajaxUrl,
				{
					action: asString( config.action ) || 'carttap_generate_content',
					nonce: nonce,
					product_id: String( productId ),
					title: title,
					highlights: highlights,
					tone: tone
				},
				GENERATE_TIMEOUT_MS
			)
				.then( handleOutcome )
				.catch( function () {
					showError( t( 'genericError' ) );
				} )
				.then( function () {
					setBusy( false );
				} );
		}

		/* ---- Insertion ---- */

		function editorIdFor( field ) {
			const fieldConfig = isObject( editorConfig[ field ] ) ? editorConfig[ field ] : {};
			const fallback = field === 'short' ? 'excerpt' : 'content';
			return asString( fieldConfig.editorId ) || fallback;
		}

		/**
		 * @param {{field:string, html:string, mode:string, confirmKey:string, doneKey:string}} options
		 */
		function insertIntoEditor( options ) {
			const binding = getEditorBinding( editorIdFor( options.field ) );

			if ( ! binding ) {
				showError( t( 'editorUnavailable' ) );
				return;
			}

			const existing = readEditor( binding );
			const hasContent = hasMeaningfulContent( existing );

			// Never silently overwrite existing content.
			if ( hasContent && ! window.confirm( t( options.confirmKey ) ) ) {
				return;
			}

			let next = options.html;
			if ( hasContent && options.mode === 'append' ) {
				next = existing.replace( /\s+$/, '' ) + '\n\n' + options.html;
			}

			writeEditor( binding, next );
			clearError();
			showNotice( t( options.doneKey ) );
		}

		function handleInsert( kind ) {
			const result = state.result;
			if ( ! result || state.busy ) {
				return;
			}

			try {
				if ( kind === 'full' ) {
					insertIntoEditor( {
						field: 'full',
						html: result.fullHtml,
						mode: 'replace',
						confirmKey: 'confirmReplaceFull',
						doneKey: 'insertedFull'
					} );
				} else if ( kind === 'short' ) {
					insertIntoEditor( {
						field: 'short',
						html: result.shortHtml,
						mode: 'replace',
						confirmKey: 'confirmReplaceShort',
						doneKey: 'insertedShort'
					} );
				} else if ( kind === 'bullets' ) {
					const bulletConfig = isObject( editorConfig.bullets ) ? editorConfig.bullets : {};
					const field = bulletConfig.target === 'short' ? 'short' : 'full';
					const mode = bulletConfig.mode === 'replace' ? 'replace' : 'append';
					let confirmKey = 'confirmAppendBullets';

					if ( mode === 'replace' ) {
						confirmKey = field === 'short' ? 'confirmReplaceShort' : 'confirmReplaceFull';
					}

					insertIntoEditor( {
						field: field,
						html: result.bulletsHtml,
						mode: mode,
						confirmKey: confirmKey,
						doneKey: 'insertedBullets'
					} );
				}
			} catch ( e ) {
				showError( t( 'genericError' ) );
			}
		}

		/* ---- Wire up ---- */

		renderTitle();
		renderCounter();
		setInsertEnabled( false );

		if ( el.generate && ! canGenerate ) {
			el.generate.disabled = true;
		}

		if ( titleInput ) {
			titleInput.addEventListener( 'input', renderTitle );
			titleInput.addEventListener( 'change', renderTitle );
		}

		if ( el.title ) {
			el.title.addEventListener( 'input', function () {
				// Manual edit stops mirroring; clearing the field resumes it.
				state.titleEdited = el.title.value.trim() !== '';
			} );
		}

		if ( el.highlights ) {
			el.highlights.addEventListener( 'input', renderCounter );
		}

		if ( el.generate ) {
			el.generate.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				onGenerate();
			} );
		}

		root.addEventListener( 'click', function ( event ) {
			const target = event.target;
			const button = target && typeof target.closest === 'function'
				? target.closest( '[data-carttap-insert]' )
				: null;

			if ( ! button || ! root.contains( button ) ) {
				return;
			}

			event.preventDefault();

			if ( button.disabled ) {
				return;
			}

			handleInsert( button.getAttribute( 'data-carttap-insert' ) );
		} );
	}

	/* ------------------------------------------------------------------
	 * Module 2: Settings page – Test Connection
	 *
	 * The request carries only the action and nonce. The server tests with
	 * the API key it already has saved; the browser never sees or sends it.
	 * ---------------------------------------------------------------- */

	function initSettingsPage() {
		const button = byId( 'carttap-test-connection' ) || document.querySelector( '[data-carttap-test-connection]' );

		if ( ! button ) {
			return;
		}

		const config = isObject( window.carttapSettings ) ? window.carttapSettings : {};
		const t = createTranslator( config.i18n );

		let result = byId( 'carttap-test-connection-result' ) || document.querySelector( '[data-carttap-test-result]' );
		if ( ! result ) {
			result = document.createElement( 'span' );
			result.className = 'carttap-test-result';
			result.setAttribute( 'role', 'status' );
			result.setAttribute( 'aria-live', 'polite' );
			if ( button.parentNode ) {
				button.parentNode.insertBefore( result, button.nextSibling );
			}
		}

		let spinner = byId( 'carttap-test-spinner' );
		if ( ! spinner ) {
			spinner = document.createElement( 'span' );
			spinner.className = 'spinner';
			spinner.setAttribute( 'aria-hidden', 'true' );
			if ( button.parentNode ) {
				button.parentNode.insertBefore( spinner, result );
			}
		}

		const resultHasLiveRegion = result.hasAttribute( 'aria-live' ) || result.hasAttribute( 'role' );
		let busy = false;

		function setResult( state, message ) {
			result.classList.remove( 'is-loading', 'is-success', 'is-error' );
			result.classList.add( 'is-' + state );
			result.setAttribute( 'data-state', state );
			result.textContent = message;

			if ( ! resultHasLiveRegion ) {
				announce( message, state === 'error' ? 'assertive' : 'polite' );
			}
		}

		function setBusy( value ) {
			busy = value;
			button.disabled = value;
			button.setAttribute( 'aria-busy', value ? 'true' : 'false' );
			spinner.classList.toggle( 'is-active', value );
		}

		function handleOutcome( outcome ) {
			if ( outcome.kind === 'success' ) {
				let message = t( 'testSuccess' );
				if ( isObject( outcome.data ) && typeof outcome.data.message === 'string' && outcome.data.message ) {
					message = outcome.data.message.slice( 0, MAX_ERROR_LENGTH );
				}
				setResult( 'success', message );
				return;
			}

			if ( outcome.kind === 'error' ) {
				setResult( 'error', outcome.message || t( 'testFailed' ) );
				return;
			}

			if ( outcome.kind === 'network' ) {
				setResult( 'error', t( 'networkError' ) );
				return;
			}

			setResult( 'error', t( 'genericError' ) ); // Malformed response.
		}

		button.addEventListener( 'click', function ( event ) {
			event.preventDefault();

			if ( busy ) {
				return;
			}

			const ajaxUrl = asString( config.ajaxUrl ) || asString( window.ajaxurl );
			const nonce = asString( config.nonce );

			if ( ! ajaxUrl || ! nonce ) {
				setResult( 'error', t( 'genericError' ) );
				return;
			}

			const hadFocus = document.activeElement === button;

			setBusy( true );
			setResult( 'loading', t( 'testing' ) );

			postAjax(
				ajaxUrl,
				{
					action: asString( config.action ) || 'carttap_test_connection',
					nonce: nonce
				},
				TEST_TIMEOUT_MS
			)
				.then( handleOutcome )
				.catch( function () {
					setResult( 'error', t( 'genericError' ) );
				} )
				.then( function () {
					setBusy( false );
					if ( hadFocus ) {
						button.focus();
					}
				} );
		} );
	}

	/* ------------------------------------------------------------------
	 * Bootstrap
	 * ---------------------------------------------------------------- */

	function safely( callback ) {
		try {
			callback();
		} catch ( e ) {
			if ( window.console && typeof window.console.error === 'function' ) {
				window.console.error( 'CartTap:', e );
			}
		}
	}

	function init() {
		safely( initProductEditor );
		safely( initSettingsPage );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );


/**
 * Light / Dark theme toggle for the CartTap AI Writer meta box.
 *
 * Shares the localStorage key `carttap_theme` ('light' | 'dark') with the
 * Settings page. The `storage` event keeps other open CartTap tabs in sync.
 * The theme attribute is applied only to the CartTap panel and its own
 * postbox, never to other WordPress or WooCommerce UI.
 */
( function () {
	'use strict';

	var KEY = 'carttap_theme';
	var root = document.getElementById( 'carttap-ai-writer-app' );
	var toggle = root ? root.querySelector( '.carttap-theme-toggle' ) : null;
	var postbox = ( root && typeof root.closest === 'function' ) ? root.closest( '.postbox.carttap-postbox' ) : null;

	if ( ! root || ! toggle ) {
		return;
	}

	function readTheme() {
		try {
			return window.localStorage.getItem( KEY ) === 'dark' ? 'dark' : 'light';
		} catch ( e ) {
			return 'light';
		}
	}

	function saveTheme( theme ) {
		try {
			window.localStorage.setItem( KEY, theme );
		} catch ( e ) {}
	}

	function applyTheme( theme ) {
		var label = toggle.getAttribute( theme === 'dark' ? 'data-label-light' : 'data-label-dark' );

		root.setAttribute( 'data-carttap-theme', theme );
		if ( postbox ) {
			postbox.setAttribute( 'data-carttap-theme', theme );
		}

		toggle.setAttribute( 'aria-pressed', theme === 'dark' ? 'true' : 'false' );
		if ( label ) {
			toggle.setAttribute( 'aria-label', label );
			toggle.setAttribute( 'title', label );
		}
	}

	applyTheme( readTheme() );

	toggle.addEventListener( 'click', function () {
		var next = root.getAttribute( 'data-carttap-theme' ) === 'dark' ? 'light' : 'dark';
		applyTheme( next );
		saveTheme( next );
	} );

	window.addEventListener( 'storage', function ( event ) {
		if ( event.key === KEY ) {
			applyTheme( readTheme() );
		}
	} );
}() );