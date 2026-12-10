<?php
/**
 * The template for displaying dynamic content.
 *
 * @link https://developer.wordpress.org/themes/basics/template-hierarchy/
 *
 * @package Astra Addon
 * @since 4.3.0
 */

// $args is set when included via astra_addon_get_template(); on a core template include the id comes from the static property set in override_template_include().
$is_core_include = ! isset( $args['template_id'] );
$template_id     = $is_core_include ? absint( Astra_Ext_Advanced_Hooks_Markup::$overridden_template_id ) : absint( $args['template_id'] );

if ( $template_id ) {
	$template_args = array( 'template_id' => $template_id );

	// Core's include skips astra_addon_get_template(), so fire its template-part actions here to keep them bracketing the render.
	if ( $is_core_include ) {
		do_action( 'astra_addon_before_template_part', 'advanced-hooks/template/dynamic-content.php', '', __FILE__, $template_args );
	}

	Astra_Ext_Advanced_Hooks_Markup::render_overridden_template( $template_id );

	if ( $is_core_include ) {
		do_action( 'astra_addon_after_template_part', 'advanced-hooks/template/dynamic-content.php', '', __FILE__, $template_args );
	}
}
