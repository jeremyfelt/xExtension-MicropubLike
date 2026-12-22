# Micropub Like

A [FreshRSS](https://freshrss.org) extension that likes articles on your own site through [Micropub](https://micropub.spec.indieweb.org/).

Each article gets a heart next to its star. Clicking it sends a like of the article's link to your Micropub endpoint and adds a label, "Liked" by default, to the article. A filled heart means the article has that label.

The heart is in the article footer in the normal and reader views, including the global view's panel. It follows the theme like the star does, and shows as ♡ when icons are emojis.

## Install

Clone into FreshRSS's `extensions/` folder:

```sh
cd /path/to/FreshRSS/extensions
git clone https://github.com/jeremyfelt/xExtension-MicropubLike.git
```

Then enable **Micropub Like** under *Settings → Extensions*. Each user enables and configures it for themselves. Tested with FreshRSS 1.30.

## Configure

Open the extension's settings (the gear icon) and fill in:

- **Micropub endpoint:** the `href` of your site's `<link rel="micropub">`. For WordPress with the Micropub plugin, that's usually `https://example.org/wp-json/micropub/1.0/endpoint`.
- **Token:** an access token with the `create` scope. With the WordPress IndieAuth plugin, make one under *Users → Manage Tokens*. Its expiry defaults to 3600 seconds, so set it to `0`, or every like after the first hour fails with a 401.
- **Send the article's title as `name`:** on by default.
- **Label:** the label added to liked articles.

The heart shows once the endpoint and token are both saved. A blank token field keeps the saved token.

## The request

A form-encoded POST, with the token in an `Authorization: Bearer` header:

```
h=entry&like-of=https://example.com/an-article/&name=An+article
```

A `201` or `202` counts as success. Anything else shows the status and the server's `error_description` in a FreshRSS notification, and goes to the user log.

What the like becomes is up to your site. The WordPress Micropub plugin makes it a `post`. Its `micropub_post_type` filter can route likes to another post type. It also uses `name` as the post title.

## What will bite

- **The label is the only record.** It is what stops a second like of the same article. Remove it and the heart posts again. Delete the like on your site and the label stays. Changing the label setting makes earlier likes look unliked.
- **There's no unlike.** Undo a like on your site.
- **The token is stored in plain text** in `data/users/<user>/config.php`, like FreshRSS's other user settings. The settings form never prints it.
- **Endpoints on private addresses are blocked.** The request goes through the same check as FreshRSS's feed requests, so a site on `localhost` or a LAN address needs an entry in `internal_host_allowlist` in `data/config.php`. A proxy in `curl_options` is used if set.
- **`name` changes how some sites treat the post.** A Micropub server may see a post with a name as an article and not a note. Turn off the title setting if your likes show up as articles.
- **The request times out after 20 seconds.**

## Reader Layout

If the page has Reader Layout's article bar (`.rl-article-bar`), the heart is also added there, after the bar's star.

## License

Copyright 2026 Jeremy Felt.

This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation; either version 2 of the License, or (at your option) any later version. See [LICENSE](LICENSE).
