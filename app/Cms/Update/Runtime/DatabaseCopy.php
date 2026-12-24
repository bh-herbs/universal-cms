<?php

namespace App\Cms\Update\Runtime;

use PDO;
use Pdo\Mysql;
use RuntimeException;

/**
 * Копия базы средствами PHP, частями. SQLite: копия файла. MySQL и MariaDB: дамп, где каждый запрос занимает одну
 * строку; его можно загрузить и вручную через phpMyAdmin.
 *
 * В одной базе с CMS могут жить таблицы другого сайта. Копию снимаем со всех, а возвращаем свои таблицы и те,
 * чьё устройство изменилось: данные чужого сайта, которые он записал тем временем, не теряются.
 */
final class DatabaseCopy
{
    private const ROWS = 500;

    private const INSERT_BYTES = 262144;

    private const FILE_BYTES = 4194304;

    /**
     * @param  string  $file  файл базы SQLite
     * @param  array<int, string>  $own  таблицы CMS до обновления, с префиксом
     * @param  array<int, string>  $new  таблицы, которые могли создать новые миграции, с префиксом
     */
    public function __construct(private PDO $pdo, private bool $sqlite, private string $file, private string $directory, private array $own = [], private array $new = [])
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        if (! $sqlite) {
            // Одинаковые правила для записи и чтения: перевод строки внутри значения записывается как \n.
            $pdo->exec('SET NAMES utf8mb4');
            $pdo->exec("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO', time_zone = '+00:00', foreign_key_checks = 0, unique_checks = 0");
        }
    }

    /**
     * @param  array<string, mixed>  $cursor  место, на котором остановились
     * @param  callable(): bool  $enough
     * @return bool копия готова
     */
    public function backup(array &$cursor, callable $enough): bool
    {
        Files::directory($this->directory);

        return $this->sqlite ? $this->copyFile($this->file, $this->directory.'/database.sqlite', $cursor, $enough) : $this->dump($cursor, $enough);
    }

    /**
     * @param  array<string, mixed>  $cursor
     * @param  callable(): bool  $enough
     */
    public function restore(array &$cursor, callable $enough): bool
    {
        if (! $this->sqlite) {
            return $this->load($cursor, $enough);
        }

        // Рядом с базой, чтобы замена была одним действием.
        if (! $this->copyFile($this->directory.'/database.sqlite', $this->file.'.cms-restore', $cursor, $enough)) {
            return false;
        }

        if (! @rename($this->file.'.cms-restore', $this->file)) {
            throw new RuntimeException('Cannot put the copy of the database back');
        }

        foreach (['-wal', '-shm', '-journal'] as $suffix) {
            is_file($this->file.$suffix) && @unlink($this->file.$suffix);
        }

        return true;
    }

    public function isReady(): bool
    {
        return is_file($this->directory.($this->sqlite ? '/database.sqlite' : '/database.json'));
    }

    /** @param  array<string, mixed>  $cursor */
    private function copyFile(string $from, string $to, array &$cursor, callable $enough): bool
    {
        if (! isset($cursor['bytes'])) {
            // Всё, что лежит в журнале, должно попасть в сам файл.
            if ($from === $this->file) {
                $this->pdo->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetchAll();
            }

            $cursor = ['bytes' => 0];
            is_file($to.'.part') && @unlink($to.'.part');
        }

        clearstatcache();
        $size = (int) filesize($from);
        $source = fopen($from, 'rb');
        $target = fopen($to.'.part', 'cb');

        if (! $source || ! $target) {
            throw new RuntimeException("Cannot copy {$from}");
        }

        ftruncate($target, $cursor['bytes']);
        fseek($target, $cursor['bytes']);
        fseek($source, $cursor['bytes']);

        while ($cursor['bytes'] < $size) {
            $part = (string) fread($source, self::FILE_BYTES);

            if ($part === '' || fwrite($target, $part) !== strlen($part)) {
                throw new RuntimeException('Cannot write the copy of the database: is the disk full?');
            }

            $cursor['bytes'] += strlen($part);

            if ($cursor['bytes'] < $size && $enough()) {
                fclose($source);
                fclose($target);

                return false;
            }
        }

        fclose($source);
        fclose($target);
        clearstatcache();

        if (filesize($to.'.part') !== $size) {
            throw new RuntimeException('The copy of the database is not complete');
        }

        $check = new PDO('sqlite:'.$to.'.part');
        $answer = $check->query('PRAGMA quick_check(1)')->fetchColumn();
        $check = null;

        if ($answer !== 'ok') {
            throw new RuntimeException('The copy of the database is damaged: '.$answer);
        }

        foreach (['-wal', '-shm', '-journal'] as $suffix) {
            is_file($to.'.part'.$suffix) && @unlink($to.'.part'.$suffix);
        }

        return @rename($to.'.part', $to) || throw new RuntimeException("Cannot write {$to}");
    }

    /** @param  array<string, mixed>  $cursor */
    private function dump(array &$cursor, callable $enough): bool
    {
        $path = $this->directory.'/database.sql';

        if (! isset($cursor['tables'])) {
            $header = "SET NAMES utf8mb4;\nSET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO', time_zone = '+00:00', foreign_key_checks = 0, unique_checks = 0;\n";
            is_file($this->directory.'/database.json') && @unlink($this->directory.'/database.json');
            $this->write($path, 0, $header);
            $cursor = ['tables' => $this->tables(), 'bytes' => strlen($header), 'done' => [], 'after' => null];
        }

        while ($cursor['tables']) {
            $table = $cursor['tables'][0];

            if ($cursor['after'] === null) {
                $create = $this->createStatement($table);
                $text = 'DROP TABLE IF EXISTS '.$this->name($table).";\n{$create};\n";
                $this->write($path, $cursor['bytes'], $text);
                $cursor['done'][$table] = ['start' => $cursor['bytes'], 'end' => 0, 'shape' => $this->shape($create)];
                $cursor['bytes'] += strlen($text);
                $cursor['after'] = ['offset' => 0, 'key' => null];
            }

            if ($this->dumpRows($path, $table, $cursor)) {
                $cursor['done'][$table]['end'] = $cursor['bytes'];
                array_shift($cursor['tables']);
                $cursor['after'] = null;
            }

            if ($cursor['tables'] && $enough()) {
                return false;
            }
        }

        // Файл с оглавлением появляется последним: по нему видно, что дамп полный.
        $this->write($this->directory.'/database.json.part', 0, json_encode($cursor['done'], JSON_THROW_ON_ERROR));

        return @rename($this->directory.'/database.json.part', $this->directory.'/database.json') || throw new RuntimeException('Cannot write the copy of the database');
    }

    /**
     * Одна порция строк таблицы.
     *
     * @param  array<string, mixed>  $cursor
     * @return bool таблица закончилась
     */
    private function dumpRows(string $path, string $table, array &$cursor): bool
    {
        $columns = $keys = [];

        foreach ($this->pdo->query('SHOW COLUMNS FROM '.$this->name($table))->fetchAll(PDO::FETCH_ASSOC) as $column) {
            // Вычисляемые колонки база заполнит сама.
            if (! preg_match('/\b(VIRTUAL|STORED|PERSISTENT) GENERATED\b/i', (string) $column['Extra'])) {
                $columns[$column['Field']] = preg_match('/^(tiny|medium|long)?blob|^(var)?binary|^bit|^geometry|^point|^polygon/i', $column['Type']) === 1;
            }

            $column['Key'] === 'PRI' && $keys[] = $column['Field'];
        }

        $select = implode(', ', array_map(fn (string $name, bool $binary) => $binary ? "HEX({$this->name($name)}) AS {$this->name($name)}" : $this->name($name), array_keys($columns), $columns));
        $order = $keys ? ' ORDER BY '.implode(', ', array_map(fn (string $key) => 't.'.$this->name($key), $keys)) : '';
        $byKey = count($keys) === 1 && isset($columns[$keys[0]]) && ! $columns[$keys[0]];
        $where = $byKey && $cursor['after']['key'] !== null ? ' WHERE t.'.$this->name($keys[0]).' > '.$this->pdo->quote((string) $cursor['after']['key']) : '';
        $limit = $byKey ? (string) self::ROWS : $cursor['after']['offset'].', '.self::ROWS;

        // Без буфера в памяти держится одна строка, а не все: в строке может быть большая статья.
        $this->pdo->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, false);
        $rows = $this->pdo->query("SELECT {$select} FROM {$this->name($table)} AS t{$where}{$order} LIMIT {$limit}", PDO::FETCH_ASSOC);
        $start = 'INSERT INTO '.$this->name($table).' ('.implode(', ', array_map($this->name(...), array_keys($columns))).') VALUES ';
        $line = '';
        $count = 0;

        foreach ($rows as $row) {
            $values = [];

            foreach ($columns as $name => $binary) {
                $values[] = match (true) {
                    $row[$name] === null => 'NULL',
                    $binary => $row[$name] === '' ? "''" : '0x'.$row[$name],
                    default => $this->pdo->quote((string) $row[$name]),
                };
            }

            $line .= ($line === '' ? $start : ', ').'('.implode(', ', $values).')';
            $count++;
            $byKey && $cursor['after']['key'] = $row[$keys[0]];

            if (strlen($line) > self::INSERT_BYTES) {
                $this->append($path, $cursor, $line.";\n");
                $line = '';
            }
        }

        $rows->closeCursor();
        $rows = null;
        $this->pdo->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, true);
        $line === '' || $this->append($path, $cursor, $line.";\n");
        $cursor['after']['offset'] += $count;

        return $count < self::ROWS;
    }

    /** @param  array<string, mixed>  $cursor */
    private function load(array &$cursor, callable $enough): bool
    {
        $index = json_decode((string) @file_get_contents($this->directory.'/database.json'), true);
        $file = @fopen($this->directory.'/database.sql', 'rb');

        if (! is_array($index) || ! $file) {
            throw new RuntimeException('The copy of the database is missing');
        }

        if (! isset($cursor['tables'])) {
            // Список запоминаем до первого изменения: после обрыва таблица уже не покажет, что её устройство менялось.
            $cursor = ['at' => null, 'tables' => array_values(array_filter(
                array_keys($index),
                fn (string $table) => in_array($table, $this->own, true) || $this->shapeNow($table) !== $index[$table]['shape'],
            ))];

            return false;
        }

        while ($cursor['tables']) {
            $table = $cursor['tables'][0];
            ['start' => $start, 'end' => $end] = $index[$table];
            fseek($file, $cursor['at'] ?? $start);

            while (ftell($file) < $end) {
                $line = fgets($file);

                if ($line === false || ! str_ends_with($line, ";\n")) {
                    throw new RuntimeException('The copy of the database is damaged');
                }

                $this->pdo->exec(substr($line, 0, -2));
                $cursor['at'] = ftell($file);

                if ($cursor['at'] < $end && $enough()) {
                    fclose($file);

                    return false;
                }
            }

            array_shift($cursor['tables']);
            $cursor['at'] = null;
        }

        fclose($file);

        // Таблицы, которых до обновления не было: из-за них следующая попытка остановилась бы на "table already exists".
        foreach (array_diff($this->tables(), array_keys($index)) as $table) {
            in_array($table, $this->new, true) && $this->pdo->exec('DROP TABLE IF EXISTS '.$this->name($table));
        }

        return true;
    }

    /** Повторить после обрыва можно только с начала таблицы: неизвестно, выполнился ли последний запрос. */
    public static function rewind(array $cursor): array
    {
        return array_key_exists('at', $cursor) ? ['at' => null] + $cursor : $cursor;
    }

    /** @return array<int, string> */
    private function tables(): array
    {
        $tables = [];

        foreach ($this->pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$name, $type]) {
            $type === 'BASE TABLE' && $tables[] = $name;
        }

        return $tables;
    }

    private function createStatement(string $table): string
    {
        // Перевод строки внутри текста MySQL сам записывает как \n, остальные только для красоты.
        return str_replace(["\r\n", "\n"], ' ', (string) $this->pdo->query('SHOW CREATE TABLE '.$this->name($table))->fetch(PDO::FETCH_NUM)[1]);
    }

    private function shape(string $create): string
    {
        return hash('sha256', (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $create));
    }

    private function shapeNow(string $table): ?string
    {
        return in_array($table, $this->tables(), true) ? $this->shape($this->createStatement($table)) : null;
    }

    private function name(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    /** @param  array<string, mixed>  $cursor */
    private function append(string $path, array &$cursor, string $text): void
    {
        $this->write($path, $cursor['bytes'], $text);
        $cursor['bytes'] += strlen($text);
    }

    /** Пишет с указанного места: после обрыва всё, что записали сверх запомненного, отбрасывается. */
    private function write(string $path, int $at, string $text): void
    {
        $file = @fopen($path, 'cb');
        $ok = $file && ftruncate($file, $at) && fseek($file, $at) === 0 && fwrite($file, $text) === strlen($text) && fclose($file);

        $ok || throw new RuntimeException("Cannot write {$path}: is the disk full?");
    }
}
