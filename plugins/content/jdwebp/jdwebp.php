<?php
/**
 * JD WebP - Content plugin that serves WebP copies of images.
 *
 * Usage in any article (or other content run through content plugins):
 *   {jdwebp images/headers/maple.jpg}
 *   {jdwebp https://example.com/images/headers/maple.jpg, Maple leaf}
 *
 * Works on Joomla 3.8+ and Joomla 4, 5 and 6, with PHP 5.6 to 8.x.
 * It uses only the namespaced core classes that exist in all of those
 * versions, so it does not need the Backward Compatibility plugin.
 *
 * @package     Jdwebp
 * @subpackage  Plugin.Content
 * @author      Jawad Ul Hassan <jawad@websysdynamics.com>
 * @copyright   Copyright (C) 2020 - 2026 Jawad Ul Hassan. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;

/**
 * Replaces {jdwebp image[, alt text]} tags with a <picture> element that
 * offers a WebP version first and falls back to the original image.
 *
 * @since  1.0.0
 */
class PlgContentJdwebp extends CMSPlugin
{
	/**
	 * Image types that can be converted.
	 *
	 * @var  array
	 */
	protected static $convertible = array('jpg', 'jpeg', 'png', 'gif');

	/**
	 * Largest image (in pixels) we try to convert, to avoid running out of memory.
	 *
	 * @var  integer
	 */
	const MAX_PIXELS = 40000000;

	/**
	 * Replace {jdwebp ...} tags in the content.
	 *
	 * @param   string   $context  The context of the content being passed to the plugin.
	 * @param   object   $article  The content object. Only $article->text is used.
	 * @param   mixed    $params   The content params.
	 * @param   integer  $page     The page number.
	 *
	 * @return  void
	 */
	public function onContentPrepare($context, &$article, &$params, $page = 0)
	{
		if (!is_object($article) || !isset($article->text) || !is_string($article->text))
		{
			return;
		}

		// Fast exit when the tag is not used.
		if (stripos($article->text, '{jdwebp') === false)
		{
			return;
		}

		$plugin    = $this;
		$indexing  = ($context === 'com_finder.indexer');

		$article->text = preg_replace_callback(
			'/{jdwebp\s+([^}]*)}/i',
			function ($match) use ($plugin, $indexing)
			{
				return $plugin->renderTag($match[1], $indexing);
			},
			$article->text
		);
	}

	/**
	 * Build the HTML for one tag.
	 *
	 * @param   string   $inner     Everything between "{jdwebp " and "}".
	 * @param   boolean  $indexing  True when Smart Search is indexing: return the alt text only.
	 *
	 * @return  string
	 */
	public function renderTag($inner, $indexing = false)
	{
		// Editors may wrap the URL in a link or encode "&", so clean it up first.
		$inner = html_entity_decode(strip_tags($inner), ENT_QUOTES, 'UTF-8');

		// Split on the first comma only, so alt text may contain commas.
		$parts = explode(',', $inner, 2);
		$url   = trim($parts[0]);
		$alt   = isset($parts[1]) ? trim($parts[1]) : '';

		if ($url === '' || !$this->isSafeUrl($url))
		{
			return '';
		}

		$local = $this->resolveLocalImage($url);

		if ($alt === '')
		{
			$alt = $this->altFromFilename($local ? $local['file'] : $url);
		}

		if ($indexing)
		{
			return htmlspecialchars($alt, ENT_QUOTES, 'UTF-8');
		}

		// Not a local image we can read: show it as a normal image.
		if (!$local)
		{
			return $this->imgTag($url, $alt, null);
		}

		$size    = @getimagesize($local['file']);
		$imgTag  = $this->imgTag($local['url'], $alt, $size);
		$webpUrl = $this->getWebp($local, $size);

		if ($webpUrl === null)
		{
			return $imgTag;
		}

		return '<picture>'
			. '<source type="image/webp" srcset="' . htmlspecialchars($webpUrl, ENT_QUOTES, 'UTF-8') . '">'
			. $imgTag
			. '</picture>';
	}

	/**
	 * Only allow relative URLs and http(s) URLs.
	 *
	 * @param   string  $url  The URL from the tag.
	 *
	 * @return  boolean
	 */
	protected function isSafeUrl($url)
	{
		if (preg_match('/[\x00-\x1f"<>]/', $url))
		{
			return false;
		}

		$scheme = parse_url($url, PHP_URL_SCHEME);

		if ($scheme === false)
		{
			return false;
		}

		return $scheme === null || in_array(strtolower($scheme), array('http', 'https'), true);
	}

	/**
	 * Map a URL to a convertible image file inside the site folder.
	 *
	 * @param   string  $url  The URL from the tag.
	 *
	 * @return  array|null  file, url and ext keys, or null when it is not a local image.
	 */
	protected function resolveLocalImage($url)
	{
		$parts = parse_url($url);

		if ($parts === false || empty($parts['path']))
		{
			return null;
		}

		// Absolute URL: it must point at this site (http/https and www are ignored).
		if (!empty($parts['host']))
		{
			$siteHost = Uri::getInstance()->getHost();

			if ($this->normaliseHost($parts['host']) !== $this->normaliseHost($siteHost))
			{
				return null;
			}
		}

		$path     = rawurldecode($parts['path']);
		$rootPath = rtrim(Uri::root(true), '/');

		// Absolute paths start at the web root: remove the site's sub folder, if any.
		if (substr($path, 0, 1) === '/')
		{
			if ($rootPath !== '')
			{
				if (strpos($path, $rootPath . '/') !== 0)
				{
					return null;
				}

				$path = substr($path, strlen($rootPath));
			}
		}

		$path = ltrim($path, '/');
		$ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));

		if (!in_array($ext, self::$convertible, true))
		{
			return null;
		}

		$siteRoot = realpath(JPATH_ROOT);
		$file     = realpath(JPATH_ROOT . '/' . $path);

		// Block ../ tricks and symlinks that leave the site folder.
		if ($siteRoot === false || $file === false || !is_file($file)
			|| strpos($file, rtrim($siteRoot, '/\\') . DIRECTORY_SEPARATOR) !== 0)
		{
			return null;
		}

		$relative = str_replace('\\', '/', substr($file, strlen(rtrim($siteRoot, '/\\')) + 1));

		return array(
			'file' => $file,
			'url'  => $rootPath . '/' . $this->encodePath($relative),
			'ext'  => $ext,
		);
	}

	/**
	 * Return the URL of the WebP copy, creating or refreshing it when needed.
	 *
	 * @param   array       $local  The result of resolveLocalImage().
	 * @param   array|bool  $size   The result of getimagesize().
	 *
	 * @return  string|null  The WebP URL, or null when no WebP copy is available.
	 */
	protected function getWebp(array $local, $size)
	{
		$webpFile = $local['file'] . '.webp';
		$webpUrl  = $local['url'] . '.webp';

		// Reuse the existing copy while it is newer than the original.
		if (is_file($webpFile) && filesize($webpFile) > 0 && filemtime($webpFile) >= filemtime($local['file']))
		{
			return $webpUrl;
		}

		if (!$this->canConvert($local, $size) || !is_writable(dirname($webpFile)))
		{
			return null;
		}

		$quality = (int) $this->params->get('quality', 75);
		$quality = max(1, min(100, $quality));

		return $this->convert($local['file'], $local['ext'], $webpFile, $quality) ? $webpUrl : null;
	}

	/**
	 * Check that GD can convert this image.
	 *
	 * @param   array       $local  The result of resolveLocalImage().
	 * @param   array|bool  $size   The result of getimagesize().
	 *
	 * @return  boolean
	 */
	protected function canConvert(array $local, $size)
	{
		if (!function_exists('imagewebp') || !is_array($size))
		{
			return false;
		}

		if ($size[0] * $size[1] > self::MAX_PIXELS)
		{
			return false;
		}

		// GD would keep only the first frame of an animated GIF.
		if ($local['ext'] === 'gif' && $this->isAnimatedGif($local['file']))
		{
			return false;
		}

		return true;
	}

	/**
	 * Convert an image to WebP. Writes to a temporary file first so a failed
	 * or half finished conversion never replaces a good file.
	 *
	 * @param   string   $source       The original image file.
	 * @param   string   $ext          The original image extension (lower case).
	 * @param   string   $destination  The WebP file to write.
	 * @param   integer  $quality      1 to 100.
	 *
	 * @return  boolean
	 */
	protected function convert($source, $ext, $destination, $quality)
	{
		$image = false;
		$temp  = $destination . '.' . uniqid('tmp', true);

		try
		{
			switch ($ext)
			{
				case 'jpg':
				case 'jpeg':
					$image = function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($source) : false;
					break;

				case 'png':
					$image = function_exists('imagecreatefrompng') ? @imagecreatefrompng($source) : false;
					break;

				case 'gif':
					$image = function_exists('imagecreatefromgif') ? @imagecreatefromgif($source) : false;
					break;
			}

			if (!$image)
			{
				return false;
			}

			// WebP needs a true colour image; keep transparency from PNG and GIF files.
			if (!imageistruecolor($image) && function_exists('imagepalettetotruecolor'))
			{
				imagepalettetotruecolor($image);
			}

			imagealphablending($image, false);
			imagesavealpha($image, true);

			$ok = @imagewebp($image, $temp, $quality);

			// Some old GD versions write an odd sized file; WebP files are never empty.
			if ($ok && is_file($temp) && filesize($temp) > 0 && @rename($temp, $destination))
			{
				return true;
			}
		}
		catch (\Throwable $e)
		{
			// PHP 7+: fall through to the clean up below.
		}
		catch (\Exception $e)
		{
			// PHP 5: fall through to the clean up below.
		}

		if (is_file($temp))
		{
			@unlink($temp);
		}

		return false;
	}

	/**
	 * Build the <img> tag.
	 *
	 * @param   string      $src   The image URL.
	 * @param   string      $alt   The alt text.
	 * @param   array|null  $size  The result of getimagesize(), if known.
	 *
	 * @return  string
	 */
	protected function imgTag($src, $alt, $size)
	{
		$attributes = array(
			'src' => $src,
			'alt' => $alt,
		);

		if (is_array($size) && $size[0] > 0 && $size[1] > 0)
		{
			$attributes['width']  = (int) $size[0];
			$attributes['height'] = (int) $size[1];
		}

		$class = trim((string) $this->params->get('css_class', ''));

		if ($class !== '')
		{
			$attributes['class'] = $class;
		}

		if ((int) $this->params->get('lazy', 1) === 1)
		{
			$attributes['loading']  = 'lazy';
			$attributes['decoding'] = 'async';
		}

		$html = '<img';

		foreach ($attributes as $name => $value)
		{
			$html .= ' ' . $name . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '"';
		}

		return $html . '>';
	}

	/**
	 * Turn "my-photo_01.jpg" into "my photo 01".
	 *
	 * @param   string  $path  A file path or URL.
	 *
	 * @return  string
	 */
	protected function altFromFilename($path)
	{
		$name = pathinfo((string) parse_url($path, PHP_URL_PATH), PATHINFO_FILENAME);

		return trim(preg_replace('/[\s_-]+/', ' ', rawurldecode($name)));
	}

	/**
	 * Lower case a host name and drop a leading "www.".
	 *
	 * @param   string  $host  The host name.
	 *
	 * @return  string
	 */
	protected function normaliseHost($host)
	{
		$host = strtolower((string) $host);

		return strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
	}

	/**
	 * URL encode each part of a relative path.
	 *
	 * @param   string  $path  A relative path using "/".
	 *
	 * @return  string
	 */
	protected function encodePath($path)
	{
		return implode('/', array_map('rawurlencode', explode('/', $path)));
	}

	/**
	 * Detect animated GIFs by counting frame headers.
	 *
	 * @param   string  $file  The GIF file.
	 *
	 * @return  boolean
	 */
	protected function isAnimatedGif($file)
	{
		$data = @file_get_contents($file);

		if ($data === false)
		{
			return false;
		}

		return preg_match_all('#\x00\x21\xF9\x04.{4}\x00[\x2C\x21]#s', $data) > 1;
	}
}
