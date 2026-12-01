<?php

namespace App\Services;

use Carbon\Carbon;

final class HarvestPredictionService
{
    /**
     * Predict harvest date and yield using the API Predictive Analysis Service
     * (combining live Open-Meteo 7-day weather forecast, chamber sensor readings,
     * and historical harvest batch records).
     *
     * @return array<string, mixed>|null
     */
    public static function predict(
        ?Carbon $fruitingStartedAt,
        string $mushroomKey,
        ?string $boxId = null,
        int $flushNumber = 1,
        ?float $substrateWeightGrams = null
    ): ?array {
        return PredictiveAnalysisService::predict(
            $fruitingStartedAt,
            $mushroomKey,
            $boxId,
            $flushNumber,
            $substrateWeightGrams
        );
    }
}
