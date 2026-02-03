<?php
declare(strict_types=1);

namespace Src\Market;

class BatchingEngine
{
    private PriceStore $store;
    private float $lastFlush;
    private array $lastEmitted = [];

    public function __construct(PriceStore $store)
    {
        $this->store = $store;
        $this->lastFlush = microtime(true);
    }

    public function onTick(string $symbol, float $price): ?float
    {
        $last = $this->lastEmitted[$symbol] ?? $price;
        
        // Umbral de cambio significativo (aprox 0.02%)
        $threshold = $price * 0.0002; 

        if (abs($price - $last) > $threshold) {
            $this->lastEmitted[$symbol] = $price;
            return $price;
        }

        return null;
    }

    public function shouldFlush(): bool
    {
        return (microtime(true) - $this->lastFlush) >= 1.0;
    }

    public function flush(): array
    {
        $this->lastFlush = microtime(true);
        $batch = $this->store->flushDirty();

        foreach ($batch as $symbol => $data) {
            $this->lastEmitted[$symbol] = is_array($data) ? (float)$data['bid'] : (float)$data;
        }

        return $batch;
    }
}