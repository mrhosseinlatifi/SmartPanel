<?php
require_once dirname(__DIR__) . '/bot_file/function/helpers.php';
require_once dirname(__DIR__) . '/bot_file/function/runtime_perf.php';
require_once dirname(__DIR__) . '/media/messages.php';
class hkbot
{
	private $token;
	private $url;

	public function __construct($token)
	{
		$this->token = $token;
		$this->url = "https://api.telegram.org/bot" . $token;
	}

	public function bot($method, $data = null)
	{
		$url = $this->url . '/' . $method;
		return $this->formatResponse($this->sendRequest($url, $this->prepare($method, $data)));
	}

	// "chat_id:topic_id" (a forum topic of a group) => chat_id + message_thread_id; only send/copy/forward methods take a thread
	private function prepare($method, $data)
	{
		if (is_array($data) && isset($data['chat_id']) && is_string($data['chat_id']) && preg_match('/^(-?\d+):(\d+)$/', $data['chat_id'], $m)) {
			$data['chat_id'] = $m[1];
			if (preg_match('/^(send|copy|forward)/i', (string) $method) && !isset($data['message_thread_id'])) {
				$data['message_thread_id'] = (int) $m[2];
			}
		}
		return $data;
	}

	// getMe, cached in APCu or a private file in the system temp dir (never in the web folder or DB);
	// an answer is used only when its id matches the token, the last cached one is the fallback
	public function me($ttl = 86400)
	{
		$bot_id = (int) explode(':', $this->token)[0];
		$key = 'hkbot_me_' . substr(hash_hmac('sha256', 'getMe', $this->token), 0, 32);
		$file = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . $key . '.json';
		$use_apcu = function_exists('apcu_fetch') && filter_var(ini_get('apc.enabled'), FILTER_VALIDATE_BOOLEAN);

		$valid = function ($cached) use ($bot_id) {
			return is_array($cached)
				&& (int) ($cached['result']['id'] ?? 0) === $bot_id
				&& preg_match('/^[A-Za-z0-9_]{3,64}$/', (string) ($cached['result']['username'] ?? ''));
		};

		$cached = null;
		if ($use_apcu) {
			$cached = apcu_fetch($key);
			if ($valid($cached)) {
				return $cached;
			}
			$cached = null;
		}
		if (is_file($file)) {
			$stored = json_decode((string) @file_get_contents($file), true);
			if ($valid($stored)) {
				$cached = $stored;
				if (filemtime($file) + $ttl > time()) {
					return $cached;
				}
			}
		}

		$response = $this->bot('getMe');
		if ($valid($response)) {
			if ($use_apcu) {
				apcu_store($key, $response, $ttl);
			}
			if (@file_put_contents($file, json_encode($response), LOCK_EX) !== false) {
				@chmod($file, 0600);
			}
			return $response;
		}

		return $cached ?? $response;
	}

	// parallel requests: [key => [method, data]] => [key => answer]; one by one without curl_multi
	public function bot_multi(array $calls)
	{
		$results = [];

		if (count($calls) < 2 || !function_exists('curl_multi_init') || !function_exists('curl_multi_exec')) {
			foreach ($calls as $key => [$method, $data]) {
				$results[$key] = $this->bot($method, $data);
			}
			return $results;
		}

		$start = runtime_perf_start();
		$multi = curl_multi_init();
		$handles = [];
		foreach ($calls as $key => [$method, $data]) {
			$ch = curl_init($this->url . '/' . $method);
			curl_setopt_array($ch, $this->curlOptions($this->prepare($method, $data)));
			curl_multi_add_handle($multi, $ch);
			$handles[$key] = $ch;
		}

		do {
			$status = curl_multi_exec($multi, $running);
			if ($running) {
				curl_multi_select($multi, 1.0);
			}
		} while ($running && $status === CURLM_OK);

		foreach ($handles as $key => $ch) {
			$results[$key] = $this->parseResponse((string) curl_multi_getcontent($ch), curl_error($ch), curl_getinfo($ch, CURLINFO_HTTP_CODE));
			curl_multi_remove_handle($multi, $ch);
			curl_close($ch);
		}
		curl_multi_close($multi);
		runtime_perf_end('telegram', $start, count($calls));

		return $results;
	}

	public function sm($chatId, $text, $replyMarkup = null)
	{
		$replyMarkup = isset($replyMarkup) ? json_encode($replyMarkup) : null;
		$data = array(
			'chat_id' => $chatId,
			'text' => $text,
			'parse_mode' => 'HTML',
			'disable_web_page_preview' => true,
			'reply_markup' => $replyMarkup
		);
		return $this->bot('sendMessage', $data);
	}

	public function sp($chatId, $file_id, $text, $replyMarkup = null)
	{
		$replyMarkup = isset($replyMarkup) ? json_encode($replyMarkup) : null;
		$data = array(
			'chat_id' => $chatId,
			'photo' => $file_id,
			'caption' => $text,
			'parse_mode' => 'HTML',
			'reply_markup' => $replyMarkup
		);
		return $this->bot('sendphoto', $data);
	}

	public function edit_keyboard($chatId, $messageId, $replyMarkup)
	{
		$replyMarkup = isset($replyMarkup) ? json_encode($replyMarkup) : null;
		$data = array(
			'chat_id' => $chatId,
			'message_id' => $messageId,
			'reply_markup' => $replyMarkup
		);
		return $this->bot('editMessageReplyMarkup', $data);
	}

	public function edit_text($chatId, $messageId, $text, $replyMarkup = null)
	{
		$replyMarkup = isset($replyMarkup) ? json_encode($replyMarkup) : null;
		$data = array(
			'chat_id' => $chatId,
			'message_id' => $messageId,
			'text' => $text,
			'parse_mode' => 'HTML',
			'disable_web_page_preview' => true,
			'reply_markup' => $replyMarkup
		);
		return $this->bot('editMessageText', $data);
	}

	public function send_rich($chatId, $html, $replyMarkup = null, $rtl = true, $mode = 'html')
	{
		$data = array(
			'chat_id' => $chatId,
			'rich_message' => $this->build_rich($html, $rtl, $mode),
		);
		if (isset($replyMarkup)) {
			$data['reply_markup'] = json_encode($replyMarkup, JSON_UNESCAPED_UNICODE);
		}
		return $this->bot('sendRichMessage', $data);
	}

	public function edit_rich($chatId, $messageId, $html, $replyMarkup = null, $rtl = true, $mode = 'html')
	{
		$data = array(
			'chat_id' => $chatId,
			'message_id' => $messageId,
			'rich_message' => $this->build_rich($html, $rtl, $mode),
		);
		if (isset($replyMarkup)) {
			$data['reply_markup'] = json_encode($replyMarkup, JSON_UNESCAPED_UNICODE);
		}
		return $this->bot('editMessageText', $data);
	}

	private function build_rich($content, $rtl, $mode)
	{
		if (!is_string($content) && !is_numeric($content)) {
			log_diagnostic_once('telegram.rich_content', media_text('diagnostics.telegram_rich_invalid_content', ['type' => gettype($content)]));
			$content = '';
		}
		$mode = ($mode === 'markdown') ? 'markdown' : 'html';
		$content = (string) $content;
		if ($rtl && $mode === 'html' && str_contains($content, '<table')) {
			// Telegram clients disagree on column order for RTL tables. Send the visual order explicitly.
			$content = $this->format_rich_table_rows($content, $table_rows);
			$rtl = $table_rows === 0;
		}
		$rich = array($mode => $content);
		if ($rtl) {
			$rich['is_rtl'] = true;
		}
		$json = json_encode($rich, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
		if ($json === false) {
			log_diagnostic_once('telegram.rich_encode', media_text('diagnostics.telegram_rich_encode_failed', ['error' => json_last_error_msg()]));
		}
		return $json;
	}

	private function format_rich_table_rows(string $html, ?int &$table_rows): string
	{
		// The bot's table templates use these cells in Persian reading order.
		$cell_pattern = '<td align="right">((?:[^<]++|<(?!/td>))*+)</td>';
		return preg_replace_callback('~<tr>((?:\s*' . $cell_pattern . ')+\s*)</tr>~', static function ($row) use ($cell_pattern) {
			preg_match_all('~' . $cell_pattern . '~', $row[1], $matches);
			$cells = [];
			foreach ($matches[1] as $column => $text) {
				$align = $column === 0 ? 'right' : 'left';
				if (trim($text) !== '') {
					// A left-to-right mark keeps alignment physical while the isolate preserves text direction.
					$lines = explode('<br/>', $text);
					$text = '&#8206;&#8296;' . implode('&#8297;<br/>&#8206;&#8296;', $lines) . '&#8297;';
				}
				$cells[] = '<td align="' . $align . '">' . $text . '</td>';
			}
			return '<tr>' . implode('', array_reverse($cells)) . '</tr>';
		}, $html, -1, $table_rows) ?? $html;
	}

	public function alert($callbackQueryId, $text = null, $showAlert = false)
	{
		$data = array(
			'callback_query_id' => $callbackQueryId,
			'text' => $text,
			'show_alert' => $showAlert,
		);
		return $this->bot('answerCallbackQuery', $data);
	}

	public function delete_msg($chatId, $messageId)
	{
		$data = array(
			'chat_id' => $chatId,
			'message_id' => $messageId
		);
		$this->bot('deleteMessage', $data);
	}

	public function getChatMember($userId)
	{
		$data = array(
			'chat_id' => $userId,
			'user_id' => $userId
		);
		$response = $this->bot('getChatMember', $data);
		if (!isset($response['result']) || !is_array($response['result'])) {
			return ['user' => ['first_name' => media_text('common.unknown_name'), 'last_name' => '']];
		}
		$result = $response['result'];
		if (isset($result['user']['first_name'])) {
			$result['user']['first_name'] = str_replace(['>', '/', '<'], '', $result['user']['first_name']);
		} else {
			$result['user']['first_name'] = media_text('common.unknown_name');
		}
		if (isset($result['user']['last_name']) && $result['user']['last_name'] !== null) {
			$result['user']['last_name'] = str_replace(['>', '/', '<'], '', $result['user']['last_name']);
		}
		return $result;
	}

	// Uncached channel checks are sent in bounded groups. Only confirmed memberships are cached.
	public function check_join($chatId, $channelId, $ttl = 0)
	{
		return $this->check_joins($chatId, [$channelId], $ttl)[0];
	}

	public function check_joins($chatId, array $channels, int $ttl = 0): array
	{
		$statuses = [];
		$pending = [];
		$keys = [];
		foreach ($channels as $index => $channel) {
			$channel = (string) $channel;
			$key = substr(hash_hmac('sha256', 'join|' . $channel . '|' . $chatId, $this->token), 0, 32);
			if ($ttl > 0 && $this->joinCacheHas($key, $ttl)) {
				$statuses[$index] = 'member';
				continue;
			}
			$statuses[$index] = 'left';
			$keys[$index] = $key;
			$target = str_starts_with($channel, '-') ? $channel : '@' . ltrim($channel, '@');
			$pending[$index] = ['getChatMember', ['chat_id' => $target, 'user_id' => $chatId]];
		}
		foreach (array_chunk($pending, 6, true) as $batch) {
			foreach ($this->bot_multi($batch) as $index => $response) {
				$status = $response['result']['status'] ?? 'left';
				if ($status === 'kicked' || ($status === 'restricted' && ($response['result']['is_member'] ?? true) === false)) {
					$status = 'left';
				}
				$statuses[$index] = $status;
				if ($ttl > 0 && in_array($status, ['member', 'administrator', 'creator', 'restricted'], true)) {
					$this->joinCacheSet($keys[$index], $ttl);
				}
			}
		}
		return $statuses;
	}

	# APCu, or marker files in a private system-temp folder (never in the web folder)
	private function joinCacheHas($key, $ttl)
	{
		if (function_exists('apcu_enabled') && apcu_enabled()) {
			$checked_at = apcu_fetch('hkbot_join_' . $key);
			return is_int($checked_at) && $checked_at > time() - $ttl;
		}
		$file = $this->joinCacheDir() . DIRECTORY_SEPARATOR . $key;
		return is_file($file) && filemtime($file) > time() - $ttl;
	}

	private function joinCacheSet($key, $ttl)
	{
		if (function_exists('apcu_enabled') && apcu_enabled()) {
			apcu_store('hkbot_join_' . $key, time(), $ttl);
			return;
		}

		$dir = $this->joinCacheDir();
		if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
			return;
		}
		@touch($dir . DIRECTORY_SEPARATOR . $key);

		if (mt_rand(1, 200) === 1) {
			$count = 0;
			foreach (new DirectoryIterator($dir) as $item) {
				if ($item->isFile() && $item->getMTime() + $ttl < time()) {
					@unlink($item->getPathname());
				}
				if (++$count >= 5000) {
					break;
				}
			}
		}
	}

	private function joinCacheDir()
	{
		return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'hkbot_join_' . substr(hash_hmac('sha256', 'joinDir', $this->token), 0, 24);
	}

	private function curlOptions($data)
	{
		$options = array(
			CURLOPT_POST => 1,
			CURLOPT_POSTFIELDS => $data,
			CURLOPT_RETURNTRANSFER => 1,
			CURLOPT_IPRESOLVE => CURL_IPRESOLVE_WHATEVER,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => 30,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_TCP_KEEPALIVE => 1,
			CURLOPT_ENCODING => '',
		);
		if (defined('CURL_HTTP_VERSION_2TLS')) {
			$options[CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_2TLS;
		}
		return $options;
	}

	// one curl handle for the whole script: the TLS connection to Telegram is reused
	private function sendRequest($url, $data)
	{
		static $connection = null;
		if ($connection === null) {
			$connection = curl_init();
			if ($connection === false) {
				$connection = null;
				log_diagnostic_once('telegram.curl_init', media_text('diagnostics.telegram_curl_init_failed'));
				return false;
			}
		}

		curl_setopt($connection, CURLOPT_URL, $url);
		curl_setopt_array($connection, $this->curlOptions($data));
		$start = runtime_perf_start();
		$response = curl_exec($connection);
		runtime_perf_end('telegram', $start);
		$error = curl_error($connection);
		$httpCode = curl_getinfo($connection, CURLINFO_HTTP_CODE);

		return $this->parseResponse($response, $error, $httpCode, true);
	}

	// $raw = true: decoded answer (or false) for bot(); otherwise the formatted array
	private function parseResponse($response, $error, $httpCode, $raw = false)
	{
		$decoded = false;

		if ($error) {
			$errorMsg = media_text('diagnostics.telegram_curl_error', ['error' => $error]);
			if (strpos($error, 'getaddrinfo') !== false) {
				$errorMsg .= media_text('diagnostics.telegram_dns_failed');
			}
			log_diagnostic_once('telegram.curl', $errorMsg);
		} elseif ($response === false || empty($response)) {
			log_diagnostic_once('telegram.empty_response', media_text('diagnostics.telegram_empty_http_response', ['status' => $httpCode]));
		} else {
			$decoded = json_decode($response, true);
			if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
				log_diagnostic_once('telegram.invalid_json', media_text('diagnostics.telegram_json_decode_failed', [
					'error' => json_last_error_msg(),
					'status' => $httpCode,
				]));
				$decoded = false;
			}
		}

		if ($raw) {
			return $decoded;
		}
		return $this->formatResponse($decoded);
	}

	private function formatResponse($response)
	{
		if ($response === false) {
			return ['ok' => false, 'result' => null, 'desc' => media_text('common.telegram_network_error')];
		}
		if (!is_array($response)) {
			return ['ok' => false, 'result' => null, 'desc' => media_text('common.telegram_invalid_response')];
		}
		if (isset($response['ok']) && $response['ok'] == 1) {
			return $response;
		}
		return [
			'ok' => false,
			'result' => null,
			'desc' => isset($response['description']) ? $response['description'] : media_text('common.unknown_error'),
			'error_code' => $response['error_code'] ?? null,
			'retry_after' => $response['parameters']['retry_after'] ?? null,
		];
	}
}
