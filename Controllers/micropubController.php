<?php
declare(strict_types=1);

/**
 * Answers the like buttons with JSON.
 */
final class FreshExtension_micropub_Controller extends FreshRSS_ActionController {
	/** The most entry IDs one state request looks up. */
	private const MAX_IDS = 200;

	/** @var array<string,mixed> */
	public static array $result = [];

	#[\Override]
	public function firstAction(): void {
		if (!FreshRSS_Auth::hasAccess()) {
			Minz_Error::error(403);
		}

		$this->view->_layout(null);
		$this->view->_path('micropub/json.phtml');
		header('Content-Type: application/json; charset=UTF-8');
		header('Cache-Control: private, no-cache, no-store, must-revalidate');
	}

	/**
	 * Lists which of the requested entries carry the like label.
	 */
	public function stateAction(): void {
		$ids = array_filter(
			explode(',', Minz_Request::paramString('ids', plaintext: true)),
			static fn(string $id): bool => ctype_digit($id)
		);

		self::$result = ['liked' => self::likedAmong(array_slice(array_values($ids), 0, self::MAX_IDS))];
	}

	/**
	 * Posts a like of an entry's link to the Micropub endpoint, then labels the entry.
	 *
	 * An entry that already has the label is not posted again.
	 */
	public function likeAction(): void {
		if (!Minz_Request::isPost()) {
			Minz_Error::error(405);
		}

		$extension = self::extension();
		if ($extension === null || !$extension->isConfigured()) {
			self::fail(409, _t('ext.micropub_like.error.not_configured'));
			return;
		}

		$id = Minz_Request::paramString('id', plaintext: true);
		$entry = ctype_digit($id) ? FreshRSS_Factory::createEntryDao()->searchById($id) : null;
		if ($entry === null) {
			self::fail(404, _t('ext.micropub_like.error.not_found'));
			return;
		}

		if (self::likedAmong([$id]) !== []) {
			self::$result = ['liked' => true];
			return;
		}

		// FreshRSS stores titles and links HTML-escaped.
		$link = htmlspecialchars_decode($entry->link(), ENT_QUOTES);
		if (preg_match('#^https?://#i', $link) !== 1) {
			self::fail(422, _t('ext.micropub_like.error.no_link'));
			return;
		}

		$fields = ['h' => 'entry', 'like-of' => $link];
		if ($extension->sendsTitle()) {
			$fields['name'] = html_entity_decode($entry->title(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}

		$response = self::post($extension->endpoint(), $extension->token(), $fields);
		if ($response['status'] !== 201 && $response['status'] !== 202) {
			Minz_Log::warning('Micropub like of ' . $link . ' failed: ' . $response['message']);
			self::fail(502, $response['message']);
			return;
		}

		self::label($id, $extension->label());
		self::$result = ['liked' => true, 'url' => $response['location']];
	}

	private static function extension(): ?MicropubLikeExtension {
		$extension = Minz_ExtensionManager::findExtension('Micropub Like');
		return $extension instanceof MicropubLikeExtension ? $extension : null;
	}

	private static function fail(int $status, string $message): void {
		http_response_code($status);
		self::$result = ['error' => $message];
	}

	/**
	 * Returns the IDs among $ids whose entries carry the like label.
	 *
	 * @param list<string> $ids
	 * @return list<string>
	 */
	private static function likedAmong(array $ids): array {
		if ($ids === []) {
			return [];
		}

		$label = self::extension()?->label() ?? MicropubLikeExtension::DEFAULT_LABEL;
		$liked = [];
		foreach (FreshRSS_Factory::createTagDao()->getTagsForEntries($ids) ?? [] as $row) {
			if ($row['name'] === $label) {
				$liked[] = (string)$row['id_entry'];
			}
		}

		return array_values(array_unique($liked));
	}

	private static function label(string $id, string $label): void {
		$tagDAO = FreshRSS_Factory::createTagDao();
		$tag = $tagDAO->searchByName($label);
		$tagId = $tag !== null ? $tag->id() : $tagDAO->addTag(['name' => $label]);

		if ($tagId === false || !$tagDAO->tagEntry($tagId, $id)) {
			Minz_Log::warning('Micropub Like could not label entry ' . $id);
		}
	}

	/**
	 * Sends a form-encoded Micropub request.
	 *
	 * Follows FreshRSS's own feed requests: the admin's cURL options apply, and
	 * without a proxy the endpoint must resolve to an address that
	 * internal_host_allowlist permits.
	 *
	 * @param array<string,string> $fields
	 * @return array{status:int,location:string,message:string}
	 */
	private static function post(string $endpoint, string $token, array $fields): array {
		$fail = static fn(string $message): array => ['status' => 0, 'location' => '', 'message' => $message];

		if (preg_match('#^https?://#i', $endpoint) !== 1) {
			return $fail(_t('ext.micropub_like.error.not_configured'));
		}

		$adminOptions = FreshRSS_Context::systemConf()->curl_options;
		$proxy = $adminOptions[CURLOPT_PROXY] ?? '';
		$resolve = [];

		// Older FreshRSS versions lack getCurlResolveInfo().
		if ((!is_string($proxy) || $proxy === '') && method_exists(FreshRSS_http_Util::class, 'getCurlResolveInfo')) {
			$info = FreshRSS_http_Util::getCurlResolveInfo($endpoint);
			if ($info === null) {
				return $fail(_t('ext.micropub_like.error.blocked'));
			}
			if ($info === false) {
				return $fail(_t('ext.micropub_like.error.unresolved'));
			}
			if (is_array($info)) {
				$resolve = $info;
			}
		}

		$ch = curl_init($endpoint);
		if ($ch === false) {
			return $fail(_t('ext.micropub_like.error.unreachable', 'cURL'));
		}

		$location = '';
		curl_setopt_array($ch, [
			CURLOPT_TIMEOUT => 20,
			CURLOPT_USERAGENT => FRESHRSS_USERAGENT,
		]);
		curl_setopt_array($ch, $adminOptions);
		curl_setopt_array($ch, [
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => http_build_query($fields),
			CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json'],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$location): int {
				if (stripos($line, 'location:') === 0) {
					$location = trim(substr($line, 9));
				}
				return strlen($line);
			},
		]);
		if ($resolve !== []) {
			curl_setopt($ch, CURLOPT_RESOLVE, $resolve);
		}

		$body = curl_exec($ch);
		$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		$curlError = curl_error($ch);

		if ($body === false) {
			return $fail(_t('ext.micropub_like.error.unreachable', $curlError));
		}

		$detail = '';
		$json = is_string($body) ? json_decode($body, true) : null;
		if (is_array($json)) {
			$value = $json['error_description'] ?? $json['error'] ?? '';
			$detail = is_string($value) ? $value : '';
		}

		$message = $detail !== ''
			? _t('ext.micropub_like.error.rejected_detail', $status, $detail)
			: _t('ext.micropub_like.error.rejected', $status);

		return ['status' => $status, 'location' => $location, 'message' => $message];
	}
}
