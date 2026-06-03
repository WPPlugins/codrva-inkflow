/**
 * Codrva Inkflow — Gutenberg block: "Content Generator".
 *
 * Editor-first design: the interactive generator UI lives only in the editor. The saved markup
 * contains the generated HTML only, so the public frontend can never trigger a (paid) generation.
 *
 * No build step — uses the WordPress global script handles registered as dependencies.
 */
(function (blocks, element, blockEditor, components) {
	'use strict';

	var el = element.createElement;
	var useBlockProps = (blockEditor && blockEditor.useBlockProps) ? blockEditor.useBlockProps : null;
	var TextControl = components.TextControl;
	var TextareaControl = components.TextareaControl;
	var SelectControl = components.SelectControl;
	var Button = components.Button;
	var Spinner = components.Spinner;

	var TONES = [
		{ label: 'Professional', value: 'professional' },
		{ label: 'Casual', value: 'casual' },
		{ label: 'Friendly', value: 'friendly' },
		{ label: 'Authoritative', value: 'authoritative' }
	];

	function generate(params, onDone, onError) {
		var body = new URLSearchParams();
		body.append('action', 'blogforge_block_generate');
		body.append('nonce', (window.blogforgeAjax && window.blogforgeAjax.nonce) || '');
		body.append('title', params.title || '');
		body.append('keywords', params.keywords || '');
		body.append('tone', params.tone || 'professional');
		body.append('word_count', params.wordCount || 0);
		body.append('format', 'article');

		fetch((window.blogforgeAjax && window.blogforgeAjax.ajaxUrl) || '', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success && res.data && typeof res.data.content === 'string') {
					onDone(res.data.content);
				} else {
					onError((res && res.data && res.data.message) || 'Generation failed.');
				}
			})
			.catch(function () { onError('An error occurred during generation.'); });
	}

	blocks.registerBlockType('blogforge-ai/content-generator', {
		title: 'Codrva Inkflow Content Generator',
		description: 'Generate AI blog content directly in the editor.',
		icon: 'edit-page',
		category: 'widgets',
		attributes: {
			title: { type: 'string', default: '' },
			keywords: { type: 'string', default: '' },
			tone: { type: 'string', default: 'professional' },
			wordCount: { type: 'number', default: 800 },
			content: { type: 'string', default: '' }
		},

		edit: function (props) {
			var attrs = props.attributes;
			var setAttrs = props.setAttributes;
			var state = element.useState(false);
			var loading = state[0];
			var setLoading = state[1];
			var errState = element.useState('');
			var error = errState[0];
			var setError = errState[1];

			var blockProps = useBlockProps ? useBlockProps() : {};

			function onGenerate() {
				if (!attrs.title || !attrs.keywords) {
					setError('Please fill in the title and keywords.');
					return;
				}
				setError('');
				setLoading(true);
				generate(attrs, function (html) {
					setAttrs({ content: html });
					setLoading(false);
				}, function (msg) {
					setError(msg);
					setLoading(false);
				});
			}

			var controls = el('div', { className: 'blogforge-ai-block-controls' },
				el('h3', null, 'Codrva Inkflow Content Generator'),
				el(TextControl, {
					label: 'Title',
					value: attrs.title,
					onChange: function (v) { setAttrs({ title: v }); }
				}),
				el(TextControl, {
					label: 'Keywords (comma-separated)',
					value: attrs.keywords,
					onChange: function (v) { setAttrs({ keywords: v }); }
				}),
				el(SelectControl, {
					label: 'Tone',
					value: attrs.tone,
					options: TONES,
					onChange: function (v) { setAttrs({ tone: v }); }
				}),
				el(TextControl, {
					label: 'Approx. word count',
					type: 'number',
					value: attrs.wordCount,
					onChange: function (v) { setAttrs({ wordCount: parseInt(v, 10) || 0 }); }
				}),
				el(Button, {
					variant: 'primary',
					isPrimary: true,
					disabled: loading,
					onClick: onGenerate
				}, loading ? 'Generating…' : 'Generate Content'),
				loading ? el(Spinner, null) : null,
				error ? el('p', { style: { color: '#d63638' } }, error) : null
			);

			var preview = attrs.content
				? el('div', {
					className: 'blogforge-ai-block-preview',
					dangerouslySetInnerHTML: { __html: attrs.content }
				})
				: el('p', { className: 'blogforge-ai-block-empty' }, 'No content generated yet.');

			return el('div', blockProps, controls, el('hr', null), preview);
		},

		save: function (props) {
			var blockProps = (useBlockProps && useBlockProps.save) ? useBlockProps.save() : {};
			// Only the generated content is persisted to the frontend (no interactive controls).
			return el('div', blockProps,
				el(element.RawHTML, null, props.attributes.content || '')
			);
		}
	});
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components);
