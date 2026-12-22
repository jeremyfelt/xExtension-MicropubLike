<?php
declare(strict_types=1);

final class MicropubLikeExtension extends Minz_Extension {
	public const DEFAULT_LABEL = 'Liked';

	#[\Override]
	public function init(): void {
		parent::init();

		$this->registerTranslates();
		$this->registerController('micropub');
		$this->registerViews();

		if (!$this->isConfigured()) {
			return;
		}

		$this->registerHook('js_vars', [$this, 'jsVars']);
		Minz_View::appendStyle($this->getFileUrl('like.css'));
		Minz_View::appendScript($this->getFileUrl('like.js'), defer: true, async: false);
	}

	/**
	 * Reports whether an endpoint and a token are saved.
	 */
	public function isConfigured(): bool {
		return $this->endpoint() !== '' && $this->token() !== '';
	}

	/**
	 * Returns the saved Micropub endpoint.
	 */
	public function endpoint(): string {
		return $this->getUserConfigurationString('endpoint') ?? '';
	}

	/**
	 * Returns the saved Micropub token.
	 */
	public function token(): string {
		return $this->getUserConfigurationString('token') ?? '';
	}

	/**
	 * Returns the label that marks liked articles, HTML-escaped as FreshRSS stores label names.
	 */
	public function label(): string {
		$label = $this->getUserConfigurationString('label') ?? '';
		return $label !== '' ? $label : self::DEFAULT_LABEL;
	}

	/**
	 * Reports whether the article's title is sent as the like's `name`.
	 */
	public function sendsTitle(): bool {
		return $this->getUserConfigurationBool('send_title') ?? true;
	}

	/**
	 * Adds the button's strings to the page's JavaScript context.
	 *
	 * @param array<string,mixed> $vars
	 * @return array<string,mixed>
	 */
	public function jsVars(array $vars): array {
		$vars['micropub_like'] = [
			'like' => _t('ext.micropub_like.like'),
			'liked' => _t('ext.micropub_like.liked'),
			'failed' => _t('ext.micropub_like.failed'),
		];

		return $vars;
	}

	/**
	 * Saves the settings form.
	 *
	 * A blank token field keeps the saved token, so the form never prints it.
	 */
	#[\Override]
	public function handleConfigureAction(): void {
		parent::handleConfigureAction();

		if (!Minz_Request::isPost()) {
			return;
		}

		$endpoint = trim(Minz_Request::paramString('endpoint', plaintext: true));
		if ($endpoint !== '' && preg_match('#^https?://#i', $endpoint) !== 1) {
			$endpoint = $this->endpoint();
		}

		$token = trim(Minz_Request::paramString('token', plaintext: true));
		if (Minz_Request::paramBoolean('forget_token')) {
			$token = '';
		} elseif ($token === '') {
			$token = $this->token();
		}

		$this->setUserConfiguration([
			'endpoint' => $endpoint,
			'token' => $token,
			'label' => trim(Minz_Request::paramString('label')),
			'send_title' => Minz_Request::paramBoolean('send_title'),
		]);
	}
}
