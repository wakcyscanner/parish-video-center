/**
 * "Parish Live" block editor UI: inspector controls + a server-rendered
 * stand-in (the real player only runs on the page itself). Written against
 * the wp.* globals so no build step is needed.
 */
(function (wp) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType('parish-video-center/live', {
		edit: function (props) {
			var attributes = props.attributes;

			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				el(
					wp.blockEditor.InspectorControls,
					{},
					el(
						wp.components.PanelBody,
						{ title: __('Live player', 'parish-video-center') },
						el(wp.components.TextControl, {
							label: __('Heading', 'parish-video-center'),
							help: __('Optional heading shown above the player.', 'parish-video-center'),
							value: attributes.title,
							onChange: function (value) { props.setAttributes({ title: value }); }
						}),
						el(wp.components.ToggleControl, {
							label: __('Show what is next', 'parish-video-center'),
							help: __('The next stream, with a countdown on the day.', 'parish-video-center'),
							checked: attributes.showNext,
							onChange: function (value) { props.setAttributes({ showNext: value }); }
						})
					)
				),
				el(wp.serverSideRender, {
					block: 'parish-video-center/live',
					attributes: attributes
				})
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
