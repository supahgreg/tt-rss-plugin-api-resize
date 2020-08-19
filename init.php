<?php
class Api_Resize_Media extends Plugin {

	const MAX_WIDTH = 1024;

	/* @var PluginHost $host */
	private $host;

	/* @var DiskCache $cache */
	private $cache;

	function about() {
		return array(1.0,
			"Resizes media on the fly (for API clients or web UI)",
			"fox");
	}

	function is_public_method($method) {
		return $method === "api_resize";
	}

	function init($host) {
		$this->host = $host;
		$this->cache = new DiskCache("images");

		$host->add_hook($host::HOOK_RENDER_ARTICLE_API, $this, 999);
		$host->add_hook($host::HOOK_ARTICLE_IMAGE, $this, 999);

		$host->add_hook($host::HOOK_PREFS_TAB, $this);
		$host->add_hook($host::HOOK_RENDER_ARTICLE_CDM, $this, 999);
		$host->add_hook($host::HOOK_RENDER_ARTICLE, $this, 999);
		$host->add_hook($host::HOOK_ENCLOSURE_ENTRY, $this, 999);
	}

	private function make_thumbnail($input_filename, $output_filename, $dim_max_x = 600, $dim_max_y = 600,
									$content_type = "", $force_stamp = false) {

		if ($content_type == "image/webp") {
			$o_im = @imagecreatefromwebp($input_filename);
		} else {
			$o_im = @imagecreatefromstring(file_get_contents($input_filename));
		}

		if ($o_im) {
			$imageinfo = @getimagesize($input_filename);

			$o_width = imagesx($o_im) ;
			$o_height = imagesy($o_im) ;

			if (max($o_width, $o_height) < max($dim_max_x, $dim_max_y)) {
				$t_height = $o_height;
				$t_width = $o_width;
			} else {
				if ($o_height > $o_width) {
					$t_height = $dim_max_x;
					$t_width = round($o_width/$o_height * $t_height);
				} else {
					$t_width = $dim_max_y;
					$t_height = round($o_height/$o_width * $t_width);
				}
			}

			//		print "$o_file : $t_file : $o_height * $o_width -> $t_height * $t_width<br>";

			$t_im = imageCreateTrueColor($t_width, $t_height);
			$need_stamp = false;

			if ($force_stamp || ($imageinfo && $imageinfo["mime"] == "image/gif" &&
									$this->is_animated_gif($input_filename))) {

				$need_stamp = true;
				imageFill($t_im, 0, 0, 0xffffff);
			/*} else { -- this might make resized image significantly larger
				imagealphablending($t_im, false);
				imagesavealpha($t_im, true); */
			}

			imageCopyResampled($t_im, $o_im, 0, 0, 0, 0,
				$t_width, $t_height, $o_width, $o_height);

			if ($need_stamp) {
				$stamp = imagecreatefrompng(__DIR__ . '/images/play-outline.png');

				if ($stamp) {
					$sx = imagesx($stamp);
					$sy = imagesy($stamp);

					imagecopy($t_im, $stamp,
						imagesx($t_im)/2 - $sx/2,
						imagesy($t_im)/2 - $sy/2,
						0, 0,
						imagesx($stamp), imagesy($stamp));
				}
			}

			/*if ($need_stamp || !$need_alpha)
				@imageJpeg($t_im, $output_filename, 75);
			else
				@imagePng($t_im, $output_filename, 5);*/

			imagewebp($t_im, $output_filename, 80);

			imageDestroy($o_im);
			imageDestroy($t_im);
		}
	}

	/** @noinspection PhpUnused */
	public function api_resize() {

		$url = rewrite_relative_url(get_self_url_prefix(), $_REQUEST["url"]);
		$width = (int) $_REQUEST["width"];
		$force_stamp = sql_bool_to_bool($_REQUEST["force_stamp"]);

		$local_filename = sha1($url);
		$flag_filename = sha1($url) . ".flag";
		$resized_filename = sha1($url) . "-$width";

		if (!$this->cache->exists($flag_filename) || $width <= 0) {
			header("Location: $url");
			return;
		}

		if ($width > Api_Resize_Media::MAX_WIDTH)
			$width = Api_Resize_Media::MAX_WIDTH;

		if ($this->cache->exists($local_filename)) {

			if ($this->cache->exists($resized_filename)) {
				header("Location: " . $this->cache->getUrl($resized_filename));
				return;
			} else {
				$this->make_thumbnail(
					$this->cache->getFullPath($local_filename),
					$this->cache->getFullPath($resized_filename),
					$width,
					$width,
					$this->cache->getMimeType($local_filename),
					$force_stamp);

				if ($this->cache->exists($resized_filename)) {
					header("Location: " . $this->cache->getUrl($resized_filename));
					return;
				} else {
					header("Location: " . $this->cache->getUrl($local_filename));
					return;
				}
			}

		} else {
			$data = fetch_file_contents(["url" => $url, "max_size" => MAX_CACHE_FILE_SIZE]);

			if ($data) {

				if ($this->cache->put($local_filename, $data)) {


					if ($this->cache->exists($resized_filename)) {
						header("Location: " . $this->cache->getUrl($resized_filename));
						return;
					} else {

						$this->make_thumbnail(
							$this->cache->getFullPath($local_filename),
							$this->cache->getFullPath($resized_filename),
							$width,
							$width,
							$this->cache->getMimeType($local_filename),
							$force_stamp);

						if ($this->cache->exists($resized_filename)) {
							header("Location: " . $this->cache->getUrl($resized_filename));
							return;
						} else {
							header("Location: " . $this->cache->getUrl($local_filename));
							return;
						}
					}

				} else {
					print $data;
				}
			} else {
				global $fetch_last_error;
				global $fetch_last_error_code;
				global $fetch_last_error_content;

				if (function_exists("imagecreate") && !isset($_REQUEST["text"])) {
					$img = imagecreate(450, 75);

					/*$bg =*/ imagecolorallocate($img, 255, 255, 255);
					$textcolor = imagecolorallocate($img, 255, 0, 0);

					imagerectangle($img, 0, 0, 450-1, 75-1, $textcolor);

					imagestring($img, 5, 5, 5, "Proxy request failed", $textcolor);
					imagestring($img, 5, 5, 30, truncate_middle($url, 46, "..."), $textcolor);
					imagestring($img, 5, 5, 55, "HTTP Code: $fetch_last_error_code", $textcolor);

					header("Content-type: image/png");
					print imagepng($img);
					imagedestroy($img);

				} else {
					header("Content-type: text/html");

					http_response_code(400);

					print "<h1>Proxy request failed.</h1>";
					print "<p>Fetch error $fetch_last_error ($fetch_last_error_code)</p>";
					print "<p>URL: $url</p>";
					print "<textarea cols='80' rows='25'>" . htmlspecialchars($fetch_last_error_content) . "</textarea>";
				}
			}
		}
	}

	private function rewrite_url_if_needed($url, $width, $force_stamp = false) {
		if (strpos($url, "data:") !== 0) {

			$local_filename = sha1($url) . "-$width";

			if ($this->cache->exists($local_filename)) {
				return $this->cache->getUrl($local_filename);
			} else {
				if ($this->cache->touch(sha1($url) . ".flag")) {
					return $this->host->get_public_method_url($this, "api_resize",
						["url" => $url, "width" => $width, "force_stamp" => $force_stamp]);
				}
			}
		}

		return $url;
	}

	private function process_article($row, $width) {
		$need_saving = false;

		$article = isset($row['headline']) ? $row['headline'] : $row['article'];

		if ($width <= 0)
			return $article;

		$doc = new DOMDocument();
		if (@$doc->loadHTML('<?xml encoding="UTF-8">' . $article["content"])) {
			$xpath = new DOMXPath($doc);
			$imgs = $xpath->query("//img[@src]");

			foreach ($imgs as $img) {
				$orig_src = $img->getAttribute("src");
				$new_src = $this->rewrite_url_if_needed($orig_src, $width);

				if ($new_src != $orig_src) {
					$need_saving = true;

					$parent = $img->parentNode;

					if ($parent && $parent->tagName != "a") {
						$img_link = $doc->createElement("a");
						$img_link->setAttribute("href", $orig_src);
						$img_link->setAttribute("target", "_blank");

						$parent->replaceChild($img_link, $img);

						$img_link->appendChild($img);
					}

					$img->setAttribute("src", $new_src);
					$img->removeAttribute("srcset");
				}
			}

			$vids = $xpath->query("//video[@poster]");

			foreach ($vids as $vid) {
				$new_poster = $this->rewrite_url_if_needed($vid->getAttribute("poster"), $width, true);

				if ($new_poster != $vid->getAttribute("poster")) {
					$vid->setAttribute("poster", $new_poster);

					$need_saving = true;
				}
			}

			$psrcs = $xpath->query("//picture/source[@src]");

			foreach ($psrcs as $src) {
				$new_src = $this->rewrite_url_if_needed($src->getAttribute("src"), $width);

				if ($new_src != $src->getAttribute("src")) {
					$src->setAttribute("src", $new_src);

					$need_saving = true;
				}
			}
		}

		if (is_array($article["attachments"])) {
			$tmp =& $article["attachments"];

			for ($i = 0; $i < count($tmp); $i++) {
				if (preg_match("/image/", $tmp[$i]["content_type"])) {
					$tmp[$i]["content_url"] = $this->rewrite_url_if_needed($tmp[$i]["content_url"], $width);
				}
			}
		}

		if ($need_saving)
			$article["content"] = $doc->saveHTML();

		return $article;
	}

	/** @noinspection PhpUnused */
	function hook_article_image($enclosures, $content, $site_url) {
		$width = (int) clean($_REQUEST["resize_width"]);

		$article = $this->process_article(["headline" => ["content" => $content]], $width);

		return ["", "", $article["content"]];
	}

	/** @noinspection PhpUnused */
	function hook_enclosure_entry($enc) {
		$force_width = (int) $this->host->get($this, "force_width", 0);

		$enc["content_url"] = $this->rewrite_url_if_needed($enc["content_url"], $force_width);

		return $enc;
	}

	/** @noinspection PhpUnused */
	function hook_render_article_cdm($row) {
		$force_width = (int) $this->host->get($this, "force_width", 0);

		return $this->process_article(["article" => $row], $force_width);
	}

	/** @noinspection PhpUnused */
	function hook_render_article($row) {
		$force_width = (int) $this->host->get($this, "force_width", 0);

		return $this->process_article(["article" => $row], $force_width);
	}

	/** @noinspection PhpUnused */
	function hook_render_article_api($row) {
		$width = (int) clean($_REQUEST["resize_width"]);

		return $this->process_article($row, $width);
	}

	// https://stackoverflow.com/questions/280658/can-i-detect-animated-gifs-using-php-and-gd
	function is_animated_gif ($filename) {
		$raw = file_get_contents($filename);

		if ($raw) {
			$offset = 0;
			$frames = 0;
			while ($frames < 2 && $offset <= 500000) {
				$where1 = strpos($raw, "\x00\x21\xF9\x04", $offset);

				if ($where1 === false) {
					break;
				} else {
					$offset = $where1 + 1;
					$where2 = strpos($raw, "\x00\x2C", $offset);
					if ($where2 === false) {
						break;
					} else {
						if ($where1 + 8 == $where2) {
							$frames++;
						}
						$offset = $where2 + 1;
					}
				}
			}
			return $frames > 1;
		}

		return false;
	}

	function hook_prefs_tab($args) {
		if ($args != "prefFeeds") return;

		$force_width = (int) $this->host->get($this, "force_width", 0);

		print "<div dojoType='dijit.layout.AccordionPane'
			title=\"<i class='material-icons'>photo</i> ".$this->__( 'Resize media on the fly (api_resize_media)')."\">";

		print "<form dojoType='dijit.form.Form'>";

		print "<script type='dojo/method' event='onSubmit' args='evt'>
			evt.preventDefault();
			if (this.validate()) {
				console.log(dojo.objectToQuery(this.getValues()));
				new Ajax.Request('backend.php', {
					parameters: dojo.objectToQuery(this.getValues()),
					onComplete: function(transport) {
						Notify.info(transport.responseText);
					}
				});
				//this.reset();
			}
			</script>";

		print_hidden("op", "pluginhandler");
		print_hidden("method", "save");
		print_hidden("plugin", "api_resize_media");

		print "<h2>" . $this->__( "Global settings") . "</h2>";

		print "<fieldset>";

		print "<label>".$this->__( "Also resize in web UI (width, 0 - disables)")."</label>";
		print "<input dojoType='dijit.form.NumberSpinner'
			required='1' name='force_width' id='api_resize_force_width' value='$force_width'> " . $this->__('pixels');

		print "</fieldset>";

		print_button("submit", $this->__( "Save"), "class='alt-primary'");

		print "</form>";

		print "</div>";
	}

	function save() {
		$force_width = (int) $_POST["force_width"];

		$this->host->set($this, "force_width", $force_width);

		echo $this->T_sprintf("Data saved (%d)", $force_width);
	}

	function api_version() {
		return 2;
	}
}
