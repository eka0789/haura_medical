<?php

namespace App\SatuSehat;

use App\SatuSehat\Auth\OAuth2Client;
use App\SatuSehat\Contracts\HttpClientInterface;
use App\SatuSehat\Contracts\TokenStoreInterface;
use App\SatuSehat\Http\FhirClient;
use App\SatuSehat\Http\HttpClient;
use App\SatuSehat\Support\Config;
use App\SatuSehat\Support\TokenStore;
use Illuminate\Support\ServiceProvider;

class SatuSehatServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Config::class, function ($app) {
            return new Config($app['config']->get('satusehat', []));
        });

        $this->app->singleton(HttpClientInterface::class, function ($app) {
            return new HttpClient($app->make(Config::class));
        });

        $this->app->singleton(TokenStoreInterface::class, function () {
            return new TokenStore;
        });

        $this->app->singleton(OAuth2Client::class, function ($app) {
            return new OAuth2Client(
                $app->make(Config::class),
                $app->make(HttpClientInterface::class),
                $app->make(TokenStoreInterface::class),
            );
        });

        $this->app->singleton(FhirClient::class, function ($app) {
            return new FhirClient(
                $app->make(Config::class),
                $app->make(HttpClientInterface::class),
                $app->make(OAuth2Client::class),
            );
        });

        $this->app->singleton(SatuSehatManager::class, function ($app) {
            return new SatuSehatManager(
                $app->make(Config::class),
                $app->make(OAuth2Client::class),
                $app->make(FhirClient::class),
            );
        });
    }
}
