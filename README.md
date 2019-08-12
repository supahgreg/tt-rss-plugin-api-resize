## Resizes images as requested by API clients

Downsamples images if an API client requests the backend to do so. Useful for
slow or unreliable network connections, i.e. mobile internet.

This plugin handles two additional parameters passed to ``getHeadlines`` or ``getArticle`` 
API call:

* ``resize_enabled`` (bool) - enable or disable resizing
* ``resize_width`` (int) - target width (or height, plugin resizes based on a larger dimension)

Images are saved in a WEBP format.

## Installation

Plugin assumes your tt-rss image cache (``cache/images``) is writable 
and GD library is available to PHP.

1. git clone to ``plugins.local/af_zz_api_resize``.
2. Enable "downsample images" option in the API client (for example, tt-rss-android)

## License

GPLv3
