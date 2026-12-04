<?php
/**
 * Server render for the sflt/schedule block.
 *
 * @package ScheduleForLibreTime
 * @var array $attributes
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
echo SFLT_Renderer::render_schedule(
	array(
		'layout'           => $attributes['layout'] ?? 'list',
		'days'             => $attributes['days'] ?? 7,
		'limit'            => $attributes['limit'] ?? 0,
		'title'            => $attributes['title'] ?? '',
		'show_end'         => ! empty( $attributes['showEnd'] ),
		'show_description' => ! empty( $attributes['showDescription'] ),
		'show_images'      => ! empty( $attributes['showImages'] ),
		'show_empty'       => ! empty( $attributes['showEmpty'] ),
		'link'             => ! empty( $attributes['link'] ),
		'weeks'            => $attributes['weeks'] ?? 2,
	),
	get_block_wrapper_attributes()
);
// phpcs:enable
