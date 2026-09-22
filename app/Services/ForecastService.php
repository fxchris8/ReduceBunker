<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class ForecastService
{
    public function predict(array $input): array
    {
        return $this->client()->post($this->url('/predict'), $input)->throw()->json();
    }

    public function predictDaily(array $input): array
    {
        return $this->client()->post($this->url('/predict-daily'), $input)->throw()->json();
    }

    public function train(): array
    {
        return $this->client()->timeout(600)->post($this->url('/train'))->throw()->json();
    }

    public function trainDaily(): array
    {
        return $this->client()->timeout(600)->post($this->url('/train-daily'))->throw()->json();
    }

    public function health(): array
    {
        return $this->client()->get($this->url('/health'))->throw()->json();
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(30);
    }

    private function url(string $path): string
    {
        return config('services.forecast.url').$path;
    }
}
