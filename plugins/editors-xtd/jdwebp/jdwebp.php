<?php
/**
 * JD WebP - Editor button that builds {jdwebp} tags.
 *
 * Adds a "WebP Image" button under the article editor. It opens a dialog to
 * pick an image from the images folder, add alt text and insert the tag.
 *
 * Works on Joomla 3.8+ and Joomla 4, 5 and 6, with PHP 5.6 to 8.x.
 *
 * @package     Jdwebp
 * @subpackage  Plugin.EditorsXtd
 * @author      Jawad Ul Hassan <jawad@websysdynamics.com>
 * @copyright   Copyright (C) 2020 - 2026 Jawad Ul Hassan. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Object\CMSObject;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

/**
 * Editor button for the JD WebP content plugin.
 *
 * @since  4.1.0
 */
class PlgEditorsXtdJdwebp extends CMSPlugin
{
	/**
	 * Image types listed in the picker.
	 *
	 * @var  array
	 */
	protected static $imageTypes = array('jpg', 'jpeg', 'png', 'gif');

	/**
	 * Most images returned to the picker.
	 *
	 * @var  integer
	 */
	const MAX_IMAGES = 3000;

	/**
	 * Display the button.
	 *
	 * @param   string   $name    The id of the editor field.
	 * @param   integer  $asset   The asset id (Joomla 4+).
	 * @param   integer  $author  The author id (Joomla 4+).
	 *
	 * @return  CMSObject|null
	 */
	public function onDisplay($name, $asset = 0, $author = 0)
	{
		if (!$this->canUse())
		{
			return null;
		}

		$this->loadLanguage();

		HTMLHelper::_('script', 'plg_editors-xtd_jdwebp/jdwebp.js', array('version' => 'auto', 'relative' => true));

		$config = array(
			'ajax'    => Uri::base(true) . '/index.php?option=com_ajax&group=editors-xtd&plugin=jdwebp&format=json&'
				. Session::getFormToken() . '=1',
			'root'    => rtrim(Uri::root(true), '/') . '/',
			'strings' => array(
				'title'    => Text::_('PLG_EDITORS-XTD_JDWEBP_DIALOG_TITLE'),
				'search'   => Text::_('PLG_EDITORS-XTD_JDWEBP_SEARCH'),
				'image'    => Text::_('PLG_EDITORS-XTD_JDWEBP_IMAGE'),
				'imageTip' => Text::_('PLG_EDITORS-XTD_JDWEBP_IMAGE_TIP'),
				'alt'      => Text::_('PLG_EDITORS-XTD_JDWEBP_ALT'),
				'altTip'   => Text::_('PLG_EDITORS-XTD_JDWEBP_ALT_TIP'),
				'preview'  => Text::_('PLG_EDITORS-XTD_JDWEBP_PREVIEW'),
				'insert'   => Text::_('PLG_EDITORS-XTD_JDWEBP_INSERT'),
				'cancel'   => Text::_('JCANCEL'),
				'loading'  => Text::_('PLG_EDITORS-XTD_JDWEBP_LOADING'),
				'none'     => Text::_('PLG_EDITORS-XTD_JDWEBP_NO_IMAGES'),
				'error'    => Text::_('PLG_EDITORS-XTD_JDWEBP_LOAD_ERROR'),
				'more'     => Text::_('PLG_EDITORS-XTD_JDWEBP_MORE'),
				'required' => Text::_('PLG_EDITORS-XTD_JDWEBP_IMAGE_REQUIRED'),
			),
		);

		// Shared settings for every editor on the page, read with Joomla.getOptions().
		$app      = Factory::getApplication();
		$document = method_exists($app, 'getDocument') && $app->getDocument() ? $app->getDocument() : Factory::getDocument();
		$document->addScriptOptions('plg_editors-xtd_jdwebp', $config);

		/*
		 * The onclick code is printed raw inside a double quoted HTML attribute by the
		 * button layout, and run with new Function() by the TinyMCE "CMS Content" menu
		 * (Joomla 4+). So it must not contain double quotes or HTML special characters.
		 */
		$editorId = preg_replace('/[^A-Za-z0-9_\-\.:\[\]]/', '', (string) $name);
		$onclick  = "if(window.JdWebp){JdWebp.open('" . $editorId . "');}return false;";

		$button = new CMSObject;
		$button->set('modal', false);
		$button->set('class', 'btn');
		$button->set('link', '#');
		$button->set('text', Text::_('PLG_EDITORS-XTD_JDWEBP_BUTTON'));
		$button->set('name', 'image');
		$button->set('icon', 'image');

		$button->set('onclick', $onclick);

		return $button;
	}

	/**
	 * Return the list of images for the picker (called through com_ajax).
	 *
	 * URL: index.php?option=com_ajax&group=editors-xtd&plugin=jdwebp&format=json&<token>=1
	 *
	 * @return  array
	 *
	 * @throws  \RuntimeException  When the token or permission check fails.
	 */
	public function onAjaxJdwebp()
	{
		if (!Session::checkToken('get'))
		{
			throw new \RuntimeException('Invalid token', 403);
		}

		if (!$this->canUse())
		{
			throw new \RuntimeException('Not allowed', 403);
		}

		$folder = $this->getImageFolder();
		$base   = realpath(JPATH_ROOT . '/' . $folder);
		$root   = realpath(JPATH_ROOT);

		if ($base === false || $root === false || !is_dir($base))
		{
			return array('folder' => $folder, 'images' => array(), 'truncated' => false);
		}

		$found = array();
		$count = 0;

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
				function ($current)
				{
					// Skip hidden files and folders.
					return substr($current->getFilename(), 0, 1) !== '.';
				}
			),
			\RecursiveIteratorIterator::LEAVES_ONLY,
			\RecursiveIteratorIterator::CATCH_GET_CHILD
		);

		foreach ($iterator as $file)
		{
			if (!$file->isFile() || !in_array(strtolower($file->getExtension()), self::$imageTypes, true))
			{
				continue;
			}

			$count++;
			$found[] = array($file->getMTime(), $file->getPathname());
		}

		// Newest first.
		usort($found, function ($a, $b)
		{
			return $b[0] - $a[0];
		});

		$truncated = count($found) > self::MAX_IMAGES;
		$found     = array_slice($found, 0, self::MAX_IMAGES);
		$rootLen   = strlen(rtrim($root, '/\\')) + 1;
		$images    = array();

		foreach ($found as $item)
		{
			$images[] = str_replace('\\', '/', substr($item[1], $rootLen));
		}

		return array('folder' => $folder, 'images' => $images, 'truncated' => $truncated, 'total' => $count);
	}

	/**
	 * Only users who can create or edit content get the button.
	 *
	 * @return  boolean
	 */
	protected function canUse()
	{
		$app  = Factory::getApplication();
		$user = method_exists($app, 'getIdentity') && $app->getIdentity() ? $app->getIdentity() : Factory::getUser();

		if (!$user || $user->guest)
		{
			return false;
		}

		foreach (array('core.create', 'core.edit', 'core.edit.own') as $action)
		{
			if ($user->authorise($action, 'com_content'))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * The folder to list, relative to the site root. Never outside the site.
	 *
	 * @return  string
	 */
	protected function getImageFolder()
	{
		$folder = trim(str_replace('\\', '/', (string) $this->params->get('folder', 'images')), '/');

		if ($folder === '' || strpos('/' . $folder . '/', '/../') !== false)
		{
			$folder = 'images';
		}

		return $folder;
	}
}
