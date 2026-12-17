<?php

namespace Webkul\Core;

use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

class ElasticSearch
{
    /**
     * Map configuration array keys with ES ClientBuilder setters
     *
     * @var array
     */
    protected $configMappings = [
        'retries'  => 'setRetries',
        'caBundle' => 'setCABundle',
    ];

    /**
     * Make a new connection.
     */
    protected function makeConnection(?string $name = null, bool $configureIndices = true): Client
    {
        throw_unless(config('elasticsearch.enabled'), \Exception::class, 'ElasticSearch is disabled in the env file.');

        $connection = $name ?: $this->getDefaultConnection();

        $config = $this->getConnectionConfig($connection);

        $clientBuilder = ClientBuilder::create();

        if ($connection === 'default') {
            /**
             * Build default connection
             */
            $clientBuilder->setHosts($config['hosts'])
                ->setBasicAuthentication($config['user'] ?: '', $config['pass'] ?: '');
        } elseif ($connection === 'api') {
            /**
             * Build API key connection
             */
            $clientBuilder->setHosts($config['hosts'])
                ->setApiKey($config['key']);
        } elseif ($connection === 'cloud') {
            /**
             * Build Elastic Cloud connection
             */
            $clientBuilder->setElasticCloudId($config['id']);

            if ($config['api_key']) {
                $clientBuilder->setApiKey($config['api_key']);
            } else {
                $clientBuilder->setBasicAuthentication($config['user'], $config['pass']);
            }
        }

        /**
         * Set additional client configuration
         */
        foreach ($this->configMappings as $key => $method) {
            $value = Arr::get(config('elasticsearch'), $key);

            if (! is_null($value)) {
                $clientBuilder->$method($value);
            }
        }

        if (! $configureIndices) {
            $clientBuilder->setHttpClient(new GuzzleClient)
                ->setHttpClientOptions(['connect_timeout' => 2, 'timeout' => 5]);
        }

        $client = $clientBuilder->build();

        // Now, after establishing the connection, update the index settings
        if ($configureIndices) {
            $this->updateMaxResultWindow($client);
        }

        return $client;
    }

    private function updateMaxResultWindow(Client $client): void
    {
        // Setting the max_result_window to a large value
        $params = [
            'index' => '_all',
            'body'  => [
                'index' => [
                    'max_result_window' => 1000000000,
                ],
            ],
        ];

        try {
            $response = $client->indices()->putSettings($params);

            Log::info("Max result window updated successfully.\n");
        } catch (\Exception $e) {
            Log::error('Error updating max_result_window: '.$e->getMessage()."\n");
        }
    }

    /**
     * Get the default connection.
     */
    public function getDefaultConnection(): string
    {
        return config('elasticsearch.connection');
    }

    /**
     * Get the configuration for a named connection.
     *
     *
     * @return mixed
     *
     * @throws \InvalidArgumentException
     */
    protected function getConnectionConfig(string $name)
    {
        $connections = config('elasticsearch.connections');

        throw_if(null === $config = Arr::get($connections, $name), \InvalidArgumentException::class, "Elasticsearch connection [$name] not configured.");

        return $config;
    }

    public static function testConnection(): bool
    {
        try {
            $instance = new self;
            $client = $instance->makeConnection(configureIndices: false);
            $client->getTransport()->setRetries(0);
            $client->info();

            return true;
        } catch (\Exception $e) {
            Log::error('Elasticsearch connection test failed: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Dynamically pass methods to the default connection.
     *
     * @return mixed
     */
    public function __call(string $method, array $parameters)
    {
        return call_user_func_array([$this->makeConnection(), $method], $parameters);
    }
}
