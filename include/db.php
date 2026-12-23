<?php
require_once __DIR__ . '/Medoo.php';
require_once dirname(__DIR__) . '/media/messages.php';
require_once dirname(__DIR__) . '/bot_file/function/runtime_perf.php';
use Medoo\Medoo;

# the same Medoo, but what an admin writes is also queued for the admin log (admin_log_db, bot_file/function/function_tel.php)
class HkMedoo extends Medoo
{
	public function exec(string $statement, array $map = [], ?callable $callback = null): ?PDOStatement
	{
		$start = runtime_perf_start();
		try {
			return parent::exec($statement, $map, $callback);
		} finally {
			runtime_perf_end('database', $start);
		}
	}

	public function insert(string $table, array $values, ?string $primaryKey = null): ?PDOStatement
	{
		$result = parent::insert($table, $values, $primaryKey);
		$this->audit('insert', $table, $values, null, $result);
		return $result;
	}

	public function update(string $table, $data, $where = null): ?PDOStatement
	{
		$result = parent::update($table, $data, $where);
		$this->audit('update', $table, $data, $where, $result);
		return $result;
	}

	public function delete(string $table, $where): ?PDOStatement
	{
		$result = parent::delete($table, $where);
		$this->audit('delete', $table, null, $where, $result);
		return $result;
	}

	private function audit(string $op, string $table, $data, $where, $result): void
	{
		if ($result && function_exists('admin_log_db')) {
			$write = static function () use ($op, $table, $data, $where) {
				try {
					admin_log_db($op, $table, $data, $where);
				} catch (\Throwable $e) {
					error_log(media_text('diagnostics.database_audit_failed', ['error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]));
				}
			};
			if (isset($GLOBALS['wallet_after_commit'])) {
				$GLOBALS['wallet_after_commit'][] = $write;
			} else {
				$write();
			}
		}
	}
}

$db = new HkMedoo([
	'type' => 'mysql',
	'host' => localhost,
	'database' => db_name,
	'username' => db_username,
	'password' => db_password,
	'charset' => 'utf8mb4',
	'collation' => 'utf8mb4_general_ci',
	'prefix' => prefix,
	'option' => [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_CASE => PDO::CASE_NATURAL,
	]
]);
