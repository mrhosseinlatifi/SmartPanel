<?php
class api
{
	protected $timeout = 60;
	protected $connect_timeout = 30;

	public function balance($api)
	{
		if ($api['smart_panel']) {
			$url = $api['api_url'];
			$data = ['key' => $api['api_key'], 'action' => 'balance'];
			$result = $this->rq($url, 'POST', $data, md5($url));
			if ($result['result']) {
				$b = number_format($result['data']['balance']) . ' ' . strtoupper($result['data']['currency']) ?: 'Error';
				return ['result' => true, 'balance' => $b];
			} else {
				error_log('error balance : ' . $result['data']['error'] . ' - api : ' . $api['name']);
				return ['result' => false, 'balance' => 'Error'];
			}
		}
	}
	//---------------------------------------//

	public function status($api, $id)
	{
		if ($api['smart_panel']) {
			$url = $api['api_url'];
			$postFields = [
				'action' => 'status',
				'key' => $api['api_key'],
				'order' => $id,
			];
			$result = $this->rq($url, 'POST', $postFields, md5($url));

			if ($result['result']) {
				return ['result' => true, 'data' => $result['data']];
			} else {
				error_log('error status : ' . $result['data']['error'] . ' - id : ' . $id . ' - api : ' . $api['name']);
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
			$result = $this->rq($url, 'POST', $postFields, md5($url));

			if ($result['result']) {
				return ['result' => true, 'data' => $result['data']];
			} else {
				error_log('error status multi : ' . $result['data']['error'] . ' - id : ' . json_encode($ids) . ' - api : ' . $api['name']);
				return ['result' => false, 'error' => $result['data']['error']];
			}
		}
	}
	//---------------------------------------//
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

			$result = $this->rq($url, 'POST', $postFields, md5($url));
			if ($result['result']) {
				return ['result' => true, 'order' => $result['data']['order']];
			} else {
				error_log('error add order : ' . $result['data']['error'] . ' - service : ' . $service . ' - api : ' . $api['name']);
				return ['result' => false, 'error' => $result['data']['error']];
			}
		}
	}
	//---------------------------------------//
	public function services($api)
	{
		if ($api['smart_panel']) {
			$url = $api['api_url'];
			$data = ['key' => $api['api_key'], 'action' => 'services'];
			$result = $this->rq($url, 'POST', $data, md5($url));
			if ($result['result']) {
				return $result;
			} else {
				error_log('error services : ' . $result['data']['error'] . ' - api : ' . $api['name']);
				return ['result' => false, 'error' => $result['data']['error']];
			}
		}
	}

	private function rq($url, $method = 'GET', $data = [], $cookie_id = 'default')
	{
		if (strtoupper($method) === 'GET' && !empty($data)) {
			$url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($data);
		}

		$cookie_dir = ROOTPATH . '/temp/';

		if (!is_dir($cookie_dir)) {
			mkdir($cookie_dir, 0700, true);
		}

		$cookie_file = $cookie_dir . 'cookie_' . md5($cookie_id) . '.txt';

		$ch = curl_init();

		curl_setopt_array($ch, [
			CURLOPT_URL => $url,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => $this->connect_timeout,
			CURLOPT_TIMEOUT => $this->timeout,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_COOKIEJAR => $cookie_file,
			CURLOPT_COOKIEFILE => $cookie_file,
			CURLOPT_ENCODING => '',
			CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
		]);

		if (strtoupper($method) === 'POST') {
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
		}

		$response = curl_exec($ch);

		// JavaScript Cookie Challenge
		if (
			$response !== false &&
			preg_match('/var\s+cookieName\s*=\s*"_dgjsc"/', $response) &&
			preg_match('/var\s+hval\s*=\s*"([a-zA-Z0-9:_-]+)"/', $response, $value) &&
			preg_match('/var\s+exp\s*=\s*"(\d+)"/', $response, $expires)
		) {
			$effective_url = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
			$host = parse_url($effective_url, PHP_URL_HOST);
			$scheme = parse_url($effective_url, PHP_URL_SCHEME);
			$secure = $scheme === 'https' ? 'TRUE' : 'FALSE';

			if ($host && (int) $expires[1] > time()) {
				$cookie = implode("\t", [
					$host,
					'FALSE',
					'/',
					$secure,
					$expires[1],
					'_dgjsc',
					$value[1]
				]);

				// Add cookie to cURL cookie engine
				if (curl_setopt($ch, CURLOPT_COOKIELIST, $cookie)) {
					// Retry original request with cookie
					$response = curl_exec($ch);
				}
			}
		}

		$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$curl_error = curl_error($ch);
		$curl_errno = curl_errno($ch);

		// Save cookies to file
		curl_setopt($ch, CURLOPT_COOKIELIST, 'FLUSH');

		curl_close($ch);

		if (file_exists($cookie_file)) {
			chmod($cookie_file, 0600);
		}

		if ($curl_errno || $response === false || $response === '') {
			error_log('error curl : code ' . $curl_errno . ' txt : ' . $curl_error . ' - url : ' . $url);

			return [
				'result' => false,
				'data' => ['error' => $curl_error ?: 'Empty response']
			];
		}

		$decoded = json_decode($response, true);

		if (is_array($decoded) && !empty($decoded['error'])) {
			$error = $decoded['error'];

			if (is_array($error)) {
				$error = json_encode($error, JSON_UNESCAPED_UNICODE);
			}

			return [
				'result' => false,
				'data' => ['error' => $error]
			];
		}

		if ($http_code < 200 || $http_code >= 300) {
			return [
				'result' => false,
				'data' => ['error' => 'HTTP ' . $http_code]
			];
		}

		if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
			return [
				'result' => false,
				'data' => ['error' => 'Invalid JSON or null response']
			];
		}

		return [
			'result' => true,
			'data' => $decoded
		];
	}
}
