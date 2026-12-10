<?php

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

JLoader::import('adapter.mvc.models.form');

/**
 * VikChannelManager plugin ACL model.
 *
 * @since 	1.0
 * @see 	JModelForm
 */
class VikChannelManagerModelAcl extends JModelForm
{
	/**
	 * A list containing the roles to ignore.
	 *
	 * @var array
	 */
	private $ignores = ['administrator'];

	/**
	 * @override
	 * Updates the ACL for the existing Wordpress user roles.
	 *
	 * @param 	array 	 &$data  The array data containing the ACL rules.
	 *
	 * @return 	boolean  True on success, otherwise false.
	 */
	public function save(&$data)
	{
		foreach ($data as $slug => $actions)
		{
			$role = get_role($slug);

			if (!$role)
			{
				continue;
			}

			foreach ($actions as $cap => $has)
			{
				$has = (int) $has;

				if ($has === -1)
				{
					// inherit cap, skip it
					continue;
				}

				// always adjust CAP in case of "allowed", even if the role should be skipped
				if (!in_array($slug, $this->ignores) || $has === 1)
				{
					$b = $role->add_cap($cap, (bool) $has);
				}
			}
		}

		return true;
	}
}
