<?php
declare(strict_types=1);

namespace Src\Market;

class PriceStore
{
    private array $prices = [];
    private array $dirty = [];

    public function __construct()
    {
        $this->prices = [
            'EURUSD' => 1.0850,
            'GBPUSD' => 1.2650,
            'USDJPY' => 147.30,
            'AUDUSD' => 0.6520,
        ];
    }

    public function set(string $symbol, mixed $data): void
    {
        $this->prices[$symbol] = $data;
        $this->dirty[$symbol] = true;
    }

    public function flushDirty(): array
    {
        $batch = [];
        foreach ($this->dirty as $symbol => $_) {
            $batch[$symbol] = $this->prices[$symbol];
        }
        $this->dirty = [];
        return $batch;
    }

    public function get(string $symbol)
    {
        return $this->prices[$symbol] ?? null;
    } 

    public function getAll(): array
    {
        $simplePrices = [];
        foreach ($this->prices as $symbol => $data) {
            $simplePrices[$symbol] = is_array($data) ? (float)$data['bid'] : (float)$data;
        }
        return $simplePrices;
    }
}