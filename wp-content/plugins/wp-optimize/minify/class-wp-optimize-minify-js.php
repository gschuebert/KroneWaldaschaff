<?php

if (!defined('ABSPATH')) die('No direct access allowed');

use MatthiasMullie\Minify;

/**
 * Subclass of MatthiasMullie\Minify\JS that prevents the library from reading
 * local files. The plugin only ever passes JS code here, never a file path.
 */
class WP_Optimize_Minify_JS extends Minify\JS {

	/**
	 * Only JS code is passed in, never a path, so the library must never
	 * read files.
	 *
	 * @param string $path
	 * @return bool
	 */
	protected function canImportFile($path) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- $path is required by the parent interface
		return false;
	}
}
