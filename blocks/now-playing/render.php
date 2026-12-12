<?php
/**
 * Server render for the sflt/now-playing block.
 *
 * @package ScheduleForLibreTime
 * @var array $attributes
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
echo SFLT_Renderer::render_now(
	array(
		'show_track'  => ! empty( $attributes['showTrack'] ),
		'show_next'   => ! empty( $attributes['showNext'] ),
		'show_image'  => ! empty( $attributes['showImage'] ),
		'show_player' => ! isset( $attributes['showPlayer'] ) || ! empty( $attributes['showPlayer'] ),
		'refresh'     => $attributes['refresh'] ?? 60,
		'label'       => $attributes['label'] ?? '',
		'align'       => $attributes['justify'] ?? 'left',
		'design'      => $attributes['design'] ?? 'standard',
		'shape'       => $attributes['shape'] ?? 'rounded',
	),
	get_block_wrapper_attributes()
);
// phpcs:enable
