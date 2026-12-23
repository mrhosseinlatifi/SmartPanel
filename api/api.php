<?php
require_once dirname(__DIR__) . '/bot_file/function/helpers.php';
require_once dirname(__DIR__) . '/bot_file/function/runtime_perf.php';
require_once dirname(__DIR__) . '/media/messages.php';
class api
{
	protected $timeout = 60;
	protected $connect_timeout = 30;

	public function __construct(int $timeout = 60, int $connect_timeout = 30)
	{
		$this->timeout = $timeout;
		$this->connect_timeout = $connect_timeout;
	}

	public function balance($api)
	{
		if ($api['smart_panel']) {
			$url = $api['api_url'];
			$data = ['key' => $api['api_key'], 'action' => 'balance'];
			$result = $this->rq($url, 'POST', $data);
			if ($result['result']) {
				$b = nformat($result['data']['balance'] ?? 0, 5, '.', ',') . ' ' . strtoupper($result['data']['currency'] ?? '');
				return ['result' => true, 'balance' => $b];
			} else {
				error_log(media_text('diagnostics.supplier_balance_failed', ['error' => $result['data']['error'], 'api' => $api['name']]));
				return ['result' => false, 'balance' => media_text('admin.supplier_balance_error')];
			}
		}
	}

	public function status($api, $id)
	{
		if ($api['smart_panel']) {
			$url = $api['api_url'];
			$postFields = [
				'action' => 'status',
				'key' => $api['api_key'],
				'order' => $id,
			];
			$result = $this->rq($url, 'POST', $postFields);

			if ($result['result']) {
				return ['result' => true, 'data' => $result['data']];
			} else {
				error_log(media_text('diagnostics.supplier_status_failed', ['error' => $result['data']['error'], 'id' => $id, 'api' => $api['name']]));
				return ['result' => false, 'error' => $result['data']['error']];
			}
		}
	}

	public function status_multi($api, $ids = [])
	{
		if ($api['smart_panel']) {
			$url = $api['api_url'];
			$postFields = [
				'action' => 'status',
				'key' => $api['api_key'],
				'orders' => implode(',', $ids),
			];
			$result = $this->rq($url, 'POST', $postFields);

			if ($result['result']) {
				return ['result' => true, 'data' => $result['data']];
			} else {
				error_log(media_text('diagnostics.supplier_batch_status_failed', [
					'error' => $result['data']['error'],
					'ids' => json_encode($ids),
					'api' => $api['name'],
				]));
				return ['result' => false, 'error' => $result['data']['error']];
			}
		}
	}
	public function add_order($api, $service, $link, $quantity, $comments = null)
	{
		if ($api['smart_panel']) {
			$url = $api['api_url'];
			$postFields = [
				'action' => 'add',
				'key' => $api['api_key'],
				'service' => $service,
				'link' => $link,
				'quantity' => $quantity,
			];
			
			if (!empty($comments) && is_array($comments)) {
				$postFields['comments'] = implode("\r\n", $comments);
			}

			$result = $this->rq($url, 'POST', $postFields);
			$order = $result['data']['order'] ?? null;
			$order = is_string($order) || is_int($order) ? trim((string) $order) : '';
			if ($result['result'] && $order !== '' && $order !== '0' && strlen($order) <= 500) {
				return ['result' => true, 'order' => $order];
			} else {
				$error = $result['data']['error'] ?? media_text('admin.supplier_order_id_missing');
				$error = is_scalar($error) ? (string) $error : json_encode($error);
				error_log(media_text('diagnostics.supplier_order_failed', ['error' => $error, 'service' => $service, 'api' => $api['name']]));
				return ['result' => false, 'error' => $error, 'definitive' => !$result['result'] && !empty($result['definitive'])];
			}
		}
	}
	public function services($api)
	{
		if ($api['smart_panel']) {
			$url = $api['api_url'];
			$data = ['key' => $api['api_key'], 'action' => 'services'];
			$result = $this->rq($url, 'POST', $data);
			if ($result['result']) {
				if (is_array($result['data'] ?? null)) {
					foreach ($result['data'] as &$service) {
						if (is_array($service) && isset($service['service'])) {
							$service['name'] = catalog_name($service['name'] ?? '', 130);
							$service['category'] = catalog_name($service['category'] ?? '', 130);
						}
					}
					unset($service);
				}
				return $result;
			} else {
				error_log(media_text('diagnostics.supplier_services_failed', ['error' => $result['data']['error'], 'api' => $api['name']]));
				return ['result' => false, 'error' => $result['data']['error']];
			}
		}
	}

	private function rq($url, $method = 'GET', $data = [])
	{
		$method = strtoupper($method);
		if ($method === 'GET' && !empty($data)) {
			$url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($data);
		}

		$host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
		$scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? '');
		if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
			return ['result' => false, 'definitive' => true, 'data' => ['error' => 'Invalid API URL']];
		}
		$port = parse_url($url, PHP_URL_PORT) ?? ($scheme === 'https' ? 443 : 80);
		$cookie_dir = ROOTPATH . '/temp/';
		if (!is_dir($cookie_dir)) {
			mkdir($cookie_dir, 0700, true);
		}

		$cookie_file = $cookie_dir . 'cookie_' . md5($host) . '.txt';
		$ch = curl_init();
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => $this->connect_timeout,
			CURLOPT_TIMEOUT => $this->timeout,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_COOKIEJAR => $cookie_file,
			CURLOPT_COOKIEFILE => $cookie_file,
			CURLOPT_ENCODING => '',
			CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
		]);

		// Preserve the HTTP method and fields on same-origin redirects.
		$request = function ($target, $request_method, $fields = []) use ($ch, $host, $scheme, $port) {
			for ($i = 0; $i < 5; $i++) {
				curl_setopt($ch, CURLOPT_URL, $target);
				if ($request_method === 'POST') {
					curl_setopt($ch, CURLOPT_POST, true);
					curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
				} else {
					curl_setopt($ch, CURLOPT_HTTPGET, true);
				}

				$start = runtime_perf_start();
				$body = curl_exec($ch);
				runtime_perf_end('supplier', $start);
				$result = [
					'body' => $body,
					'code' => curl_getinfo($ch, CURLINFO_HTTP_CODE),
					'errno' => curl_errno($ch),
					'error' => curl_error($ch),
					'url' => $target,
					'redirected' => $i > 0,
				];
				if ($result['errno'] || !in_array($result['code'], [301, 302, 307, 308], true)) {
					return $result;
				}

				$next = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
				if (!$next || strtolower(parse_url($next, PHP_URL_HOST) ?? '') !== $host
					|| strtolower(parse_url($next, PHP_URL_SCHEME) ?? '') !== $scheme
					|| (parse_url($next, PHP_URL_PORT) ?? ($scheme === 'https' ? 443 : 80)) !== $port) {
					return $result;
				}
				$target = $next;
			}
			return $result;
		};

		// Import the provider's JavaScript challenge cookie into cURL.
		$saveChallenge = function ($body) use ($ch, $host, $scheme) {
			if (!is_string($body)
				|| !preg_match('/\bcookieName\s*=\s*[\'"]_dgjsc[\'"]/', $body)
				|| !preg_match('/\bhval\s*=\s*[\'"]([a-zA-Z0-9:_-]+)[\'"]/', $body, $value)
				|| !preg_match('/\bexp\s*=\s*[\'"]?(\d+)[\'"]?/', $body, $expires)) {
				return false;
			}
			if ((int) $expires[1] <= time()) {
				error_log('Cookie challenge expired - host: ' . $host);
				return false;
			}

			$cookie = implode("\t", [$host, 'FALSE', '/', $scheme === 'https' ? 'TRUE' : 'FALSE', $expires[1], '_dgjsc', $value[1]]);
			if (!curl_setopt($ch, CURLOPT_COOKIELIST, $cookie)) {
				error_log('Error importing challenge cookie - host: ' . $host);
				return false;
			}
			curl_setopt($ch, CURLOPT_COOKIELIST, 'FLUSH');
			return true;
		};

		curl_setopt($ch, CURLOPT_COOKIELIST, 'RELOAD');
		$has_cookie = false;
		foreach (curl_getinfo($ch, CURLINFO_COOKIELIST) ?: [] as $cookie) {
			$parts = explode("\t", $cookie);
			if (count($parts) === 7 && strtolower($parts[0]) === $host && $parts[5] === '_dgjsc'
				&& (int) $parts[4] > time() && ($scheme === 'https' || $parts[3] !== 'TRUE')) {
				$has_cookie = true;
				break;
			}
		}

		// Obtain the challenge before sending POST data, especially for a new order.
		if ($method === 'POST' && !$has_cookie) {
			$check = $request($url, 'GET');
			if ($saveChallenge($check['body'])) {
				$url = $check['url'];
			}
		}

		$result = $request($url, $method, $data);
		if ($saveChallenge($result['body']) && ($data['action'] ?? '') !== 'add') {
			$result = $request($result['url'], $method, $data);
		}

		$response = $result['body'];
		$http_code = $result['code'];
		$curl_error = $result['error'];
		$curl_errno = $result['errno'];

		curl_setopt($ch, CURLOPT_COOKIELIST, 'FLUSH');
		curl_close($ch);

		if (file_exists($cookie_file)) {
			chmod($cookie_file, 0600);
		}

		if ($curl_errno || $response === false || $response === '') {
			error_log(media_text('diagnostics.supplier_request_failed', ['code' => $curl_errno, 'error' => $curl_error, 'url' => $url]));
			return ['result' => false, 'definitive' => !$result['redirected'] && in_array($curl_errno, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT], true), 'data' => ['error' => $curl_error ?: media_text('admin.supplier_empty_response')]];
		}

		$decoded = json_decode($response, true);
		if (!is_array($decoded)) {
			if (str_contains($response, '_dgjsc')) {
				$error = 'JavaScript cookie challenge';
				error_log($error . ' - host: ' . $host);
				return ['result' => false, 'definitive' => false, 'data' => ['error' => $error]];
			}

			error_log(media_text('diagnostics.supplier_json_decode_failed', [
				'error' => json_last_error() === JSON_ERROR_NONE ? 'Unexpected JSON data type' : json_last_error_msg(),
				'response' => substr($response, 0, 500),
				'url' => $url,
			]));
			$error = ($http_code < 200 || $http_code >= 300)
				? media_text('admin.supplier_http_status_detail', ['status' => $http_code, 'detail' => trim(substr($response, 0, 500))])
				: media_text('admin.supplier_invalid_json');
			return ['result' => false, 'data' => ['error' => $error]];
		}

		if ($http_code < 200 || $http_code >= 300) {
			$error = $decoded['error'] ?? media_text('admin.supplier_http_status', ['status' => $http_code]);
			$error = is_scalar($error) ? (string) $error : json_encode($error, JSON_UNESCAPED_UNICODE);
			error_log(media_text('diagnostics.supplier_http_request_failed', ['status' => $http_code, 'error' => $error, 'url' => $url]));
			return ['result' => false, 'definitive' => $http_code >= 400 && $http_code < 500 && isset($decoded['error']), 'data' => ['error' => $error, 'response' => $decoded]];
		}

		if (isset($decoded['error'])) {
			$error = $decoded['error'];
			$decoded['error'] = is_scalar($error) ? (string) $error : json_encode($error, JSON_UNESCAPED_UNICODE);
			return ['result' => false, 'definitive' => true, 'data' => $decoded];
		}
		return ['result' => true, 'definitive' => false, 'data' => $decoded];
	}
}
