/**
 * Engine constants shared by the runner and custom rules.
 */

/** Elements never scanned: the WordPress admin bar and the plugin's own UI. */
export const ENGINE_EXCLUDE = [ '#wpadminbar', '[data-accessus-ui]' ];

/** Prefix for the plugin's custom axe-core rule and check IDs. */
export const CUSTOM_PREFIX = 'accessus-';

/**
 * Hidden-content policy (M1-05). Every issue goes through reportable() in
 * index.ts, built-in axe rules included:
 *
 * - Visual rules are about what people see. They report only content that is
 *   rendered and on screen: not display:none, visibility:hidden, [hidden] or
 *   screen-reader-only. aria-hidden and inert content is still seen, so it is
 *   checked.
 * - INERT_EXEMPT_RULES, a subset, also skip inert content: rules about using
 *   controls (inert controls can't be used), and contrast rules (WCAG 1.4.3
 *   and 1.4.11 exempt inactive components; axe-core treats inert content as
 *   inactive).
 * - Rules in HIDDEN_CONTENT_RULES deliberately look at hidden content.
 * - Every other rule is about what assistive technology gets. It skips content
 *   that isn't rendered, is inert or is inside aria-hidden="true", and checks
 *   screen-reader-only content.
 */
export const VISUAL_RULES: readonly string[] = [
	'color_contrast_failure',
	'non_text_contrast',
	'text_small',
	'text_justified',
	'underlined_text',
	'text_blinking_scrolling',
	'img_animated_gif',
	'target_size',
	'focus_not_obscured',
	'reflow_overflow',
	'text_spacing_clipped',
];

export const INERT_EXEMPT_RULES: readonly string[] = [
	'target_size',
	'focus_not_obscured',
	'non_text_contrast',
	'color_contrast_failure',
];

/**
 * Rules whose subject is hidden content, or which include it on purpose: the
 * aria-hidden rule itself; media and sliders (a video in a closed tab is still
 * content); duplicate IDs (they break references wherever they are); image-map
 * areas (browsers never render <area>, the image does).
 */
export const HIDDEN_CONTENT_RULES: readonly string[] = [
	'aria_hidden',
	'missing_transcript',
	'video_present',
	'slider_present',
	'duplicate_id_aria',
	'image_map_missing_alt_text',
];
