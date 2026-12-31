<?php

namespace App\system\Debug;

use Closure;
use Throwable;

/**
 * Records what happens during one request as a tree of spans.
 *
 * A span has a type, a label and a duration. Spans opened while another one is
 * running become its children, so the tree has the same shape as the calls.
 *
 * @phpstan-type Span array{id: int, parent: ?int, type: string, label: string, detail: array<string, mixed>, start: float, time: float, failed: bool}
 */
final class Tracer {
    /** @var list<Span> */
    private array $spans = [];

    /** @var list<int> Ids of the spans that are still running. */
    private array $running = [];

    /** Nanoseconds. A float, because hrtime() returns one when the number does not fit into a 32-bit integer. */
    private float $origin = 0.0;

    public function reset(): void {
        $this->spans = $this->running = [];
        $this->origin = (float) hrtime(true);
    }

    /**
     * Runs $work inside a span and returns its result.
     *
     * @param array<string, mixed> $detail
     * @param ?Closure(mixed): array<string, mixed> $describe Adds details from the result.
     */
    public function span(string $type, string $label, Closure $work, array $detail = [], ?Closure $describe = null): mixed {
        $id = count($this->spans);
        $this->spans[] = [
            'id' => $id,
            'parent' => $this->running[array_key_last($this->running) ?? 0] ?? null,
            'type' => $type,
            'label' => $label,
            'detail' => $detail,
            'start' => $this->now(),
            'time' => 0.0,
            'failed' => false,
        ];
        $this->running[] = $id;
        try {
            $result = $work();
            if ($describe !== null) {
                $this->spans[$id]['detail'] += $describe($result);
            }
            return $result;
        } catch (Throwable $exception) {
            $this->spans[$id]['failed'] = true;
            $this->spans[$id]['detail'] += ['threw' => $exception::class . ': ' . $exception->getMessage()];
            throw $exception;
        } finally {
            array_pop($this->running);
            $this->spans[$id]['time'] = $this->now() - $this->spans[$id]['start'];
        }
    }

    /** @return list<Span> In the order they started; parents come before their children. */
    public function spans(): array {
        return $this->spans;
    }

    /** Milliseconds since reset(). */
    private function now(): float {
        return (hrtime(true) - $this->origin) / 1e6;
    }
}
