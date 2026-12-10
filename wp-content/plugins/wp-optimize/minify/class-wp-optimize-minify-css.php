<?php

if (!defined('ABSPATH')) die('No direct access allowed');

use MatthiasMullie\Minify;

/**
 * Subclass of MatthiasMullie\Minify\CSS that prevents the library from reading
 * local files. The plugin resolves @import and makes url() absolute before
 * minifying, so the library never needs to read files directly.
 */
class WP_Optimize_Minify_CSS extends Minify\CSS {

	/**
	 * The plugin only passes CSS code here, never a file path, and resolves
	 * imports and url() itself before minifying, so the library must never
	 * read files, nested imports included.
	 *
	 * @param string $path
	 * @return bool
	 */
	protected function canImportFile($path) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- $path is required by the parent interface
		return false;
	}
}
