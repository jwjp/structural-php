<?php

namespace App\system\Debug;

/** Keeps the latest traces as JSON files, so the page that shows them is a separate request. */
class TraceStore {
    private const KEEP = 30;

    /** Values under these names are not written to disk. */
    private const SECRET = '/pass|secret|token|authorization|cookie/i';

    public function __construct(private readonly string $directory) {
    }

    /** Returns the id, or null when the directory is not writable: tracing must never break a request. */
    public function save(array $trace): ?string {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            return null;
        }
        // Ids start with the time, so sorting by name is sorting by age.
        // Seconds and milliseconds are separate because their product does not fit into a 32-bit integer.
        [$fraction, $seconds] = explode(' ', microtime());
        $id = sprintf('%08x%04x%s', (int) $seconds, (int) ($fraction * 1000), bin2hex(random_bytes(2)));
        $json = json_encode(self::mask($trace), JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (@file_put_contents("{$this->directory}/{$id}.json", $json) === false) {
            return null;
        }
        foreach (array_slice($this->ids(), self::KEEP) as $old) {
            @unlink("{$this->directory}/{$old}.json");
        }
        return $id;
    }

    public function find(string $id): ?array {
        $path = "{$this->directory}/{$id}.json";
        return preg_match('/^[0-9a-f]{16}$/D', $id) && is_file($path)
            ? json_decode((string) file_get_contents($path), true) : null;
    }

    /** @return array<string, array> Id => trace, newest first. */
    public function latest(): array {
        $traces = [];
        foreach ($this->ids() as $id) {
            $traces[$id] = $this->find($id);
        }
        return array_filter($traces);
    }

    /** @return list<string> */
    private function ids(): array {
        $ids = array_map(static fn (string $path): string => basename($path, '.json'), glob("{$this->directory}/*.json") ?: []);
        rsort($ids, SORT_STRING);
        return $ids;
    }

    private static function mask(array $values): array {
        foreach ($values as $key => $value) {
            $values[$key] = match (true) {
                is_string($key) && preg_match(self::SECRET, $key) === 1 => '(hidden)',
                is_array($value) => self::mask($value),
                default => $value,
            };
        }
        return $values;
    }
}
