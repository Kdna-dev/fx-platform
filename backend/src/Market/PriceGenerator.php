<?php
declare(strict_types=1);

namespace Src\Market;

class PriceGenerator
{
    private array $symbols = ['EURUSD', 'GBPUSD', 'USDJPY', 'AUDUSD'];
    private array $basePrices = ['EURUSD' => 1.0850, 'GBPUSD' => 1.2650, 'USDJPY' => 147.30, 'AUDUSD' => 0.6520];
    private array $volatility = ['EURUSD' => 0.00003, 'GBPUSD' => 0.00005, 'USDJPY' => 0.00002, 'AUDUSD' => 0.00004];
    
    private array $drifts = [];
    private array $startPrices = [];
    private array $highs = [];
    private array $lows = [];

    public function __construct() {
        foreach ($this->symbols as $s) {
            $this->drifts[$s] = 0.000001;
            $this->startPrices[$s] = $this->basePrices[$s];
            $this->highs[$s] = $this->basePrices[$s];
            $this->lows[$s] = $this->basePrices[$s];
        }
    }

    public function tick(array $currentPrices): array {
        $symbol = $this->symbols[array_rand($this->symbols)];
        $current = $currentPrices[$symbol] ?? $this->basePrices[$symbol];
        
        $vol = $this->volatility[$symbol] * (rand(0, 100) < 5 ? 1.5 : 1);
        if (rand(0, 10000) < 5) $this->drifts[$symbol] *= -1;

        $deltaPercent = (mt_rand(-10000, 10000) / 10000) * $vol;
        $newPrice = $current * (1 + $this->drifts[$symbol] + $deltaPercent);
        
        $precision = str_contains($symbol, 'JPY') ? 3 : 5;
        $newPrice = round($newPrice, $precision);

        $bid = $newPrice;
        $ask = round($newPrice + 0.0002, $precision);

        $this->highs[$symbol] = max($this->highs[$symbol], $ask);
        $this->lows[$symbol] = min($this->lows[$symbol], $bid);

        $dayChange = round($bid - $this->startPrices[$symbol], $precision);
        $dayChangePct = ($dayChange / $this->startPrices[$symbol]) * 100;

        return [
            "instrument" => $symbol,
            "bid" => number_format($bid, $precision, '.', ''),
            "ask" => number_format($ask, $precision, '.', ''),
            "high" => number_format($this->highs[$symbol], $precision, '.', ''),
            "low" => number_format($this->lows[$symbol], $precision, '.', ''),
            "chg" => number_format($dayChange, $precision, '.', ''),
            "chg_pct" => round($dayChangePct, 2),
            "time" => date('H:i:s')
        ];
    }
}