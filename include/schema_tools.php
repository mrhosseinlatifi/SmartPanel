<?php

require_once __DIR__ . '/schema.php';

function schema_quote(string $name): string
{
    return '`' . str_replace('`', '``', $name) . '`';
}

function schema_connection(): PDO
{
    return new PDO('mysql:host=' . localhost . ';dbname=' . db_name . ';charset=utf8mb4', db_username, db_password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

function schema_column_type(string $type): string
{
    return preg_replace('/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', strtolower($type));
}

function schema_default_value(mixed $value): ?string
{
    if ($value === null) {
        return null;
    }
    $value = (string) $value;
    // MariaDB quotes character defaults in information_schema. MySQL reports their raw value.
    if (str_starts_with($value, "'") && str_ends_with($value, "'")) {
        $value = str_replace("''", "'", substr($value, 1, -1));
    }
    return preg_replace('/^(-?\d+)\.0+$/D', '$1', $value);
}

final class BotSchema
{
    public readonly array $definitions;

    public function __construct(public readonly PDO $pdo, public readonly string $prefix)
    {
        $this->definitions = bot_schema();
    }

    public function table(string $name): string
    {
        return schema_quote($this->prefix . $name);
    }

    public function snapshot(): array
    {
        $tables = [];
        $names = array_map(fn ($name) => $this->prefix . $name, array_keys($this->definitions));
        $filter = ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('
            . implode(', ', array_fill(0, count($names), '?')) . ')';
        foreach ([
            'tables' => 'TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COLLATION FROM information_schema.TABLES',
            'columns' => 'TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT, IS_NULLABLE, EXTRA, CHARACTER_SET_NAME FROM information_schema.COLUMNS',
            'indexes' => 'TABLE_NAME, INDEX_NAME, NON_UNIQUE, COLUMN_NAME, SUB_PART, INDEX_TYPE, COLLATION, SEQ_IN_INDEX FROM information_schema.STATISTICS',
        ] as $part => $select) {
            $query = $this->pdo->prepare('SELECT ' . $select . $filter . ($part === 'indexes' ? ' ORDER BY SEQ_IN_INDEX' : ''));
            $query->execute($names);
            foreach ($query as $row) {
                $name = substr($row['TABLE_NAME'], strlen($this->prefix));
                if ($part === 'tables') {
                    $tables[$name] = ['meta' => $row, 'columns' => [], 'indexes' => []];
                } elseif ($part === 'columns' && isset($tables[$name])) {
                    $tables[$name]['columns'][$row['COLUMN_NAME']] = $row;
                } elseif (isset($tables[$name]) && $part === 'indexes') {
                    $index = $row['INDEX_NAME'];
                    $tables[$name]['indexes'][$index]['unique'] = !(int) $row['NON_UNIQUE'];
                    $tables[$name]['indexes'][$index]['type'] = $row['INDEX_TYPE'];
                    $tables[$name]['indexes'][$index]['parts'][] = [
                        $row['COLUMN_NAME'],
                        $row['SUB_PART'] === null ? null : (int) $row['SUB_PART'],
                        $row['COLLATION'],
                    ];
                }
            }
        }
        return $tables;
    }

    public function columnSql(string $name, array $definition, bool $inlinePrimary = true): string
    {
        if (!$inlinePrimary) {
            $definition = array_diff($definition, ['PRIMARY KEY']);
        }
        return schema_quote($name) . ' ' . implode(' ', $definition);
    }

    public function columnDefaultSql(array $definition): ?string
    {
        foreach ($definition as $attribute) {
            if (str_starts_with($attribute, 'DEFAULT ')) {
                return substr($attribute, 8);
            }
        }
        return null;
    }

    public function createSql(string $name): string
    {
        $definitions = [];
        foreach ($this->definitions[$name] as $column => $definition) {
            $definitions[] = is_int($column) ? $definition : $this->columnSql($column, $definition);
        }
        $options = [];
        foreach (bot_table_options($name) as $key => $value) {
            $options[] = "$key=$value";
        }
        return 'CREATE TABLE ' . $this->table($name) . ' (' . implode(', ', $definitions) . ') ' . implode(' ', $options);
    }

    public function expectedIndexes(array $definitions): array
    {
        $indexes = [];
        foreach ($definitions as $name => $definition) {
            if (is_int($name)) {
                preg_match('/^(UNIQUE KEY|INDEX) (\w+) \((.+)\)$/D', $definition, $match);
                $parts = [];
                foreach (explode(', ', $match[3]) as $part) {
                    preg_match('/^(\w+)(?:\((\d+)\))?$/D', $part, $column);
                    $parts[] = [$column[1], isset($column[2]) ? (int) $column[2] : null, 'A'];
                }
                $indexes[$match[2]] = ['unique' => $match[1] === 'UNIQUE KEY', 'type' => 'BTREE', 'parts' => $parts, 'sql' => $definition];
            } elseif (in_array('PRIMARY KEY', $definition, true)) {
                $indexes['PRIMARY'] = ['unique' => true, 'type' => 'BTREE', 'parts' => [[$name, null, 'A']],
                    'sql' => 'PRIMARY KEY (' . schema_quote($name) . ')'];
            }
        }
        return $indexes;
    }

    public function columnDifferences(array $definition, array $actual): array
    {
        $different = [];
        if (schema_column_type($definition[0]) !== schema_column_type($actual['COLUMN_TYPE'])) {
            $different['type'] = 'نوع ' . $actual['COLUMN_TYPE'] . ' ← ' . $definition[0];
        }
        $defaultSql = $this->columnDefaultSql($definition);
        $default = $defaultSql === 'NULL' ? null : schema_default_value($defaultSql);
        $actualDefault = $actual['COLUMN_DEFAULT'] === 'NULL' && $actual['IS_NULLABLE'] === 'YES' ? null : $actual['COLUMN_DEFAULT'];
        if ($default !== schema_default_value($actualDefault)) {
            $different['default'] = 'پیش‌فرض دیتابیس ' . var_export(schema_default_value($actualDefault), true)
                . '، پیش‌فرض ۹.۳ ' . var_export($default, true);
        }
        if (($actual['IS_NULLABLE'] === 'NO') !== in_array('NOT NULL', $definition, true)) {
            $different['nullable'] = 'NULL';
        }
        $extra = trim(str_ireplace('DEFAULT_GENERATED', '', $actual['EXTRA']));
        if ($extra !== (in_array('AUTO_INCREMENT', $definition, true) ? 'auto_increment' : '')) {
            $different['extra'] = 'ویژگی اضافی ستون';
        }
        if ($actual['CHARACTER_SET_NAME'] !== null && $actual['CHARACTER_SET_NAME'] !== 'utf8mb4') {
            $different['charset'] = 'مجموعهٔ نویسه‌ها';
        }
        return $different;
    }

    public function indexMatches(string $name, array $expected, array $indexes): bool
    {
        unset($expected['sql']);
        if (isset($indexes[$name])) {
            return $expected === $indexes[$name];
        }
        foreach ($indexes as $existingName => $actual) {
            if ($name !== 'PRIMARY' && $existingName !== 'PRIMARY' && $expected === $actual) {
                return true;
            }
        }
        return false;
    }

    public function differences(array $tables): array
    {
        $issues = [];
        $notes = [];
        foreach ($this->definitions as $name => $definition) {
            $label = $this->prefix . $name;
            if (!isset($tables[$name])) {
                $issues[] = "$label — جدول وجود ندارد";
                continue;
            }
            $table = $tables[$name];
            if ($table['meta']['TABLE_TYPE'] !== 'BASE TABLE' || $table['meta']['ENGINE'] !== 'InnoDB') {
                $issues[] = "$label — موتور مورد انتظار InnoDB است";
            }
            if (!str_starts_with((string) $table['meta']['TABLE_COLLATION'], 'utf8mb4_')) {
                $issues[] = "$label — مجموعهٔ نویسهٔ مورد انتظار utf8mb4 است";
            }
            foreach (array_filter($definition, 'is_string', ARRAY_FILTER_USE_KEY) as $column => $expected) {
                if (!isset($table['columns'][$column])) {
                    $issues[] = "$label.$column — ستون وجود ندارد";
                } elseif ($diff = $this->columnDifferences($expected, $table['columns'][$column])) {
                    $issues[] = "$label.$column — " . implode('، ', $diff);
                }
            }
            foreach ($this->expectedIndexes($definition) as $index => $expected) {
                if (!$this->indexMatches($index, $expected, $table['indexes'])) {
                    $issues[] = "$label.$index — کلید غایب یا متفاوت است";
                }
            }
            foreach (array_diff_key($table['columns'], $definition) as $column => $extra) {
                $notes[] = "$label.$column — ستون افزوده یا قدیمی";
            }
        }
        return [$issues, $notes];
    }

    public function option(string $key): ?string
    {
        $statement = $this->pdo->prepare('SELECT option_value FROM ' . $this->table('setting_options') . ' WHERE option_key = ? LIMIT 2');
        $statement->execute([$key]);
        $values = $statement->fetchAll(PDO::FETCH_COLUMN);
        if (count($values) > 1) {
            throw new RuntimeException("تنظیم $key چند بار ثبت شده است.");
        }
        return $values[0] ?? null;
    }

    public function lockName(string $task): string
    {
        return 'smartpanel_' . md5($this->pdo->query('SELECT DATABASE()')->fetchColumn() . ':' . $this->prefix . ':' . $task);
    }
}
