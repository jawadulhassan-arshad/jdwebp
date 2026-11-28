# JD WebP

![Joomla 3.8 to 6](https://img.shields.io/badge/Joomla-3.8%20%7C%204%20%7C%205%20%7C%206-1A3867) ![PHP 5.6+](https://img.shields.io/badge/PHP-5.6%2B-777BB4) ![License GPL-2.0+](https://img.shields.io/badge/License-GPL--2.0%2B-green)

A Joomla content plugin that serves WebP versions of your images. It converts each image to WebP the first time it is shown, saves the copy next to the original, and outputs a `<picture>` element. Browsers load the smaller WebP file, and anything that can't falls back to the original image.

## Requirements

- Joomla 3.8 to 3.10, or Joomla 4, 5 or 6
- PHP 5.6 or newer (PHP 8.x recommended)
- The PHP GD extension with WebP support (`imagewebp`). Most hosts have it.
- Write permission on the folders that hold your images (usually `images/`)

One package works on every supported Joomla version. It uses only core classes that exist in all of them, so the Joomla 5 "Behaviour - Backward Compatibility" plugin is not needed.

## Install

1. Download `jdwebp.zip` from the [Releases](../../releases) page, or zip the files in this repository.
2. In Joomla go to **System > Install > Extensions** (Joomla 3: **Extensions > Manage > Install**) and upload the zip.
3. Go to **System > Manage > Plugins** (Joomla 3: **Extensions > Plugins**), search for **Content - JD WebP** and enable it.

## Use

Write the tag anywhere in an article or other content:

```
{jdwebp images/headers/maple.jpg}
{jdwebp images/headers/maple.jpg, Maple leaf on a wooden table}
{jdwebp https://yoursite.com/images/sampledata/fruitshop/apple.jpg, Red apple}
```

- The text after the first comma is the alt text. It may contain more commas. Without it, the alt text is made from the file name.
- Paths can be relative to the site root, start with `/`, or be full URLs of your own site (http, https, with or without www).
- JPG, JPEG, PNG and GIF files are converted. PNG and GIF transparency is kept. Animated GIFs and images from other sites are shown as normal images.
- The output looks like this:

```html
<picture>
  <source type="image/webp" srcset="/images/headers/maple.jpg.webp">
  <img src="/images/headers/maple.jpg" alt="Maple leaf" width="1200" height="800" loading="lazy" decoding="async">
</picture>
```

## Settings

| Setting | Default | What it does |
|---|---|---|
| WebP Quality | 75 | 50 to 100. Delete existing `.webp` files to rebuild them with a new value. |
| Lazy Loading | Yes | Adds `loading="lazy"` so images load as they scroll into view. |
| Image CSS Class | empty | Optional class for every image, such as `img-fluid`. |

## How it works

- The WebP copy is saved as `<original name>.webp` in the same folder, for example `maple.jpg.webp`. Versions before 4.0 saved `maple.webp`. You can delete those old files.
- The copy is rebuilt automatically when the original image is newer than it.
- If conversion is not possible (no WebP support in GD, folder not writable, very large or broken image), the original image is shown and the page keeps working.
- Images outside the site folder are never read, and the alt text and URLs are escaped.

## Changelog

### 4.0.0
- One package for Joomla 3.8+, 4, 5 and 6
- Outputs `<picture>` with a WebP source and the original as fallback, so page caching and CDNs work correctly
- Fixed an XSS issue: alt text and URLs are now escaped
- Blocks paths that lead outside the site folder
- No more fatal errors on upper case extensions, unsupported files or broken images
- Images no longer disappear when the URL uses a different scheme or www prefix
- Keeps PNG and GIF transparency, and skips animated GIFs
- Rebuilds the WebP copy when the original changes
- Alt text may contain commas
- Adds width, height and lazy loading attributes
- New settings: lazy loading and CSS class

### 3.0.0
- First release (March 2020)

## Troubleshooting

- **No `.webp` files appear.** Make sure the image folder is writable and that GD has WebP support (System > System Information > PHP Information, look for "WebP Support" under gd).
- **A new quality setting has no effect.** Existing copies are reused. Delete the `.webp` files to rebuild them.
- **Images from another website are not converted.** Only images stored on your own site can be converted.

## Contributing

Bug reports and pull requests are welcome. Please open an issue first for larger changes.

## Author

[Jawad Ul Hassan](https://jawadulhassan.com). Read the announcement post: [JD WebP for Joomla](https://jawadulhassan.com/2020/03/31/joomla-webp-plugin/).

## License

GNU General Public License version 2 or later. See [LICENSE](LICENSE).
