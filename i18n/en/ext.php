<?php

return [
	'micropub_like' => [
		'intro' => 'The heart on each article sends a Micropub like to your site: <code>h=entry</code>, with <code>like-of</code> set to the article’s link.',
		'endpoint' => 'Micropub endpoint',
		'endpoint_help' => 'The <code>href</code> of your site’s <code>&lt;link rel="micropub"&gt;</code>.',
		'token' => 'Token',
		'token_help' => 'An access token with the <code>create</code> scope.',
		'token_saved' => 'Saved. Leave blank to keep it.',
		'forget_token' => 'Forget the saved token',
		'send_title' => 'Send the article’s title as <code>name</code>',
		'send_title_help' => 'Some sites use it as the like’s title. Others turn any post with a name into an article.',
		'label' => 'Label',
		'label_help' => 'Added to each liked article. An article with this label can’t be liked again.',
		'like' => 'Like on your site',
		'liked' => 'Liked on your site',
		'failed' => 'The like failed.',
		'error' => [
			'not_configured' => 'Add a Micropub endpoint and token in the Micropub Like settings.',
			'not_found' => 'That article is no longer in FreshRSS.',
			'no_link' => 'This article has no link to like.',
			'blocked' => 'FreshRSS blocks requests to the endpoint’s address. An administrator can allow it with internal_host_allowlist.',
			'unresolved' => 'The endpoint’s host name didn’t resolve.',
			'unreachable' => 'Couldn’t reach the endpoint: %s',
			'rejected' => 'Your site didn’t take the like. It answered %s.',
			'rejected_detail' => 'Your site didn’t take the like. It answered %1$s: %2$s',
		],
	],
];
