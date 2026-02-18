<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

class GeoUtils {
    private HttpClientInterface $httpClient;

    public function __construct(HttpClientInterface $httpClient) {
        $this->httpClient = $httpClient;
    }

    /**
     * Get city name from coordinates using OpenStreetMap API
     */
    public function getCityFromCoordinates(float $latitude, float $longitude): ?string {
        try {
            $url = sprintf('https://nominatim.openstreetmap.org/reverse?format=json&lat=%f&lon=%f&addressdetails=1', $latitude, $longitude);
            
            $response = $this->httpClient->request('GET', $url, [
                'headers' => [
                    'User-Agent' => 'CupidoApp/1.0'
                ]
            ]);

            if ($response->getStatusCode() !== 200) {
                return null;
            }

            $data = $response->toArray();
            
            if (isset($data['address'])) {
                $addr = $data['address'];
                return $addr['city'] ?? $addr['town'] ?? $addr['village'] ?? $addr['hamlet'] ?? $addr['suburb'] ?? $addr['municipality'] ?? null;
            }
        } catch (\Exception $e) {}

        return null;
    }
}
