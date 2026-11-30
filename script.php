<?php
/**
 * JD WebP package installer script: enables both plugins on first install.
 *
 * @package     Jdwebp
 * @copyright   Copyright (C) 2020 - 2026 Jawad Ul Hassan. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;

/**
 * Installer script for pkg_jdwebp.
 */
class Pkg_JdwebpInstallerScript
{
	/**
	 * Lowest supported versions.
	 *
	 * @var  string
	 */
	protected $minimumJoomla = '3.8.0';

	/**
	 * @var  string
	 */
	protected $minimumPhp = '5.6.0';

	/**
	 * Stop the install on unsupported versions.
	 *
	 * @param   string  $type    install, update or discover_install.
	 * @param   object  $parent  The installer adapter.
	 *
	 * @return  boolean
	 */
	public function preflight($type, $parent)
	{
		if (version_compare(PHP_VERSION, $this->minimumPhp, '<'))
		{
			Factory::getApplication()->enqueueMessage('JD WebP needs PHP ' . $this->minimumPhp . ' or newer.', 'error');

			return false;
		}

		if (version_compare(JVERSION, $this->minimumJoomla, '<'))
		{
			Factory::getApplication()->enqueueMessage('JD WebP needs Joomla ' . $this->minimumJoomla . ' or newer.', 'error');

			return false;
		}

		return true;
	}

	/**
	 * Enable both plugins after a fresh install.
	 *
	 * @param   string  $type    install, update or discover_install.
	 * @param   object  $parent  The installer adapter.
	 *
	 * @return  void
	 */
	public function postflight($type, $parent)
	{
		if ($type !== 'install' && $type !== 'discover_install')
		{
			return;
		}

		$db    = Factory::getDbo();
		$query = $db->getQuery(true)
			->update($db->quoteName('#__extensions'))
			->set($db->quoteName('enabled') . ' = 1')
			->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
			->where($db->quoteName('element') . ' = ' . $db->quote('jdwebp'))
			->where($db->quoteName('folder') . ' IN (' . $db->quote('content') . ', ' . $db->quote('editors-xtd') . ')');

		try
		{
			$db->setQuery($query)->execute();
		}
		catch (\Exception $e)
		{
			Factory::getApplication()->enqueueMessage('Please enable the JD WebP plugins in the plugin manager.', 'warning');
		}
	}
}
