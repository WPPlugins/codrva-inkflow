/**
 * Codrva Inkflow: "Inkflow AI Writer" block.
 *
 * The block is only a writing tool. When the AI returns a draft, the block replaces itself with ordinary
 * paragraph, heading and list blocks, so the text is edited like any other content and no custom markup is
 * stored. Nothing is generated on the front end.
 *
 * Also registers the pre-2.2 block name (hidden from the inserter) so posts that used it keep their content,
 * with a button to turn that content into editable blocks.
 *
 * No build step: uses the WordPress script handles listed in index.asset.php.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var __ = wp.i18n.__;
	var blockEditor = wp.blockEditor;
	var components = wp.components;
	var settings = window.codrvaInkflowBlock || {};

	var TONES = [
		{ label: __( 'Professional', 'codrva-inkflow' ), value: 'professional' },
		{ label: __( 'Friendly', 'codrva-inkflow' ), value: 'friendly' },
		{ label: __( 'Casual', 'codrva-inkflow' ), value: 'casual' },
		{ label: __( 'Authoritative', 'codrva-inkflow' ), value: 'authoritative' }
	];

	function htmlToBlocks( html ) {
		return wp.blocks.rawHandler( { HTML: html } );
	}

	function generate( attrs, postId ) {
		var body = new URLSearchParams();
		body.append( 'action', 'codrva_inkflow_block_generate' );
		body.append( 'nonce', settings.nonce || '' );
		body.append( 'title', attrs.title || '' );
		body.append( 'keywords', attrs.keywords || '' );
		body.append( 'tone', attrs.tone || 'professional' );
		body.append( 'word_count', attrs.wordCount || 0 );
		body.append( 'format', 'article' );
		body.append( 'post_id', postId || 0 );

		return window.fetch( settings.ajaxUrl || '', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( res && res.success && res.data && typeof res.data.content === 'string' && res.data.content !== '' ) {
					return res.data.content;
				}
				throw new Error( ( res && res.data && res.data.message ) || __( 'Generation failed.', 'codrva-inkflow' ) );
			} );
	}

	wp.blocks.registerBlockType( 'codrva-inkflow/content-generator', {
		edit: function ( props ) {
			var attrs = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = blockEditor.useBlockProps( { className: 'codrva-inkflow-writer' } );
			var busy = useState( false );
			var error = useState( '' );
			var postId = wp.data.useSelect( function ( select ) {
				var editor = select( 'core/editor' );
				return editor ? editor.getCurrentPostId() : 0;
			}, [] );
			var replaceBlocks = wp.data.useDispatch( 'core/block-editor' ).replaceBlocks;

			if ( ! settings.canGenerate ) {
				return el( 'div', blockProps,
					el( components.Notice, { status: 'warning', isDismissible: false },
						__( 'Your role cannot generate AI content on this site.', 'codrva-inkflow' ) ) );
			}

			function onGenerate() {
				if ( ! attrs.title || ! attrs.keywords ) {
					error[ 1 ]( __( 'Add a title and a main keyword first.', 'codrva-inkflow' ) );
					return;
				}
				error[ 1 ]( '' );
				busy[ 1 ]( true );
				generate( attrs, postId ).then( function ( html ) {
					busy[ 1 ]( false );
					replaceBlocks( props.clientId, htmlToBlocks( html ) );
				} ).catch( function ( e ) {
					busy[ 1 ]( false );
					error[ 1 ]( e.message );
				} );
			}

			return el( 'div', blockProps,
				el( components.Placeholder, {
					icon: 'edit-page',
					label: __( 'Inkflow AI Writer', 'codrva-inkflow' ),
					instructions: __( 'Writes a first draft that replaces this block with normal, editable blocks. Check facts and add your own experience before publishing.', 'codrva-inkflow' )
				},
					el( 'div', { style: { width: '100%' } },
						el( components.TextControl, {
							__nextHasNoMarginBottom: true, __next40pxDefaultSize: true,
							label: __( 'Title', 'codrva-inkflow' ), value: attrs.title,
							onChange: function ( v ) { setAttributes( { title: v } ); }
						} ),
						el( components.TextControl, {
							__nextHasNoMarginBottom: true, __next40pxDefaultSize: true,
							label: __( 'Main keyword', 'codrva-inkflow' ), value: attrs.keywords,
							onChange: function ( v ) { setAttributes( { keywords: v } ); }
						} ),
						el( components.SelectControl, {
							__nextHasNoMarginBottom: true, __next40pxDefaultSize: true,
							label: __( 'Tone', 'codrva-inkflow' ), value: attrs.tone, options: TONES,
							onChange: function ( v ) { setAttributes( { tone: v } ); }
						} ),
						el( components.TextControl, {
							__nextHasNoMarginBottom: true, __next40pxDefaultSize: true,
							label: __( 'About how many words', 'codrva-inkflow' ), type: 'number', min: 200, max: 4000,
							value: attrs.wordCount,
							onChange: function ( v ) { setAttributes( { wordCount: parseInt( v, 10 ) || 0 } ); }
						} ),
						el( 'div', { style: { marginTop: '12px', display: 'flex', gap: '8px', alignItems: 'center' } },
							el( components.Button, { variant: 'primary', isBusy: busy[ 0 ], disabled: busy[ 0 ], onClick: onGenerate },
								busy[ 0 ] ? __( 'Writing…', 'codrva-inkflow' ) : __( 'Write draft', 'codrva-inkflow' ) ),
							busy[ 0 ] ? el( components.Spinner ) : null
						),
						error[ 0 ] ? el( components.Notice, { status: 'error', isDismissible: false }, error[ 0 ] ) : null
					)
				)
			);
		},
		// Nothing is saved for this block: it is replaced by normal blocks once it has written the draft.
		save: function () { return null; }
	} );

	/*
	 * Pre-2.2 block: saved its generated HTML inside a wrapper. Kept so those posts still validate and display,
	 * hidden from the inserter, with a button to convert the content into normal blocks.
	 */
	var legacyName = 'blog' + 'forge-ai/content-generator';
	wp.blocks.registerBlockType( legacyName, {
		apiVersion: 3,
		title: __( 'Inkflow content (old block)', 'codrva-inkflow' ),
		category: 'text',
		icon: 'edit-page',
		supports: { inserter: false, html: false },
		attributes: {
			title: { type: 'string', default: '' },
			keywords: { type: 'string', default: '' },
			tone: { type: 'string', default: 'professional' },
			wordCount: { type: 'number', default: 800 },
			content: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			var blockProps = blockEditor.useBlockProps();
			var replaceBlocks = wp.data.useDispatch( 'core/block-editor' ).replaceBlocks;
			return el( 'div', blockProps,
				el( components.Notice, { status: 'info', isDismissible: false },
					__( 'This content was made with an older version of Inkflow.', 'codrva-inkflow' ), ' ',
					el( components.Button, {
						variant: 'link',
						onClick: function () { replaceBlocks( props.clientId, htmlToBlocks( props.attributes.content || '' ) ); }
					}, __( 'Convert to editable blocks', 'codrva-inkflow' ) )
				),
				el( wp.element.RawHTML, null, props.attributes.content || '' )
			);
		},
		save: function ( props ) {
			return el( 'div', blockEditor.useBlockProps.save(), el( wp.element.RawHTML, null, props.attributes.content || '' ) );
		}
	} );
} )( window.wp );
