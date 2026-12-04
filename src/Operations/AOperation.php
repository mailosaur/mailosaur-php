<?php

namespace Mailosaur\Operations;


use Mailosaur\MailosaurClient;
use Mailosaur\Models\MailosaurException;

abstract class AOperation
{
    /** @var MailosaurClient */
    protected $client;

    public function __construct(MailosaurClient $client)
    {
        $this->client = $client;
    }

    /**
     * Perform request to api
     *
     * @param string $path    api path
     * @param array  $options additional curl options to set
     *
     * @return string
     * @throws \Mailosaur\Models\MailosaurException
     */
    protected function request($path, array $options = array())
    {
        $curl = curl_init($this->client->getBaseUri() . $path);

        if (count($options) > 0) {
            foreach ($options as $name => $value) {
                curl_setopt($curl, $name, $value);
            }
        }

        $this->setupStandardCurlOptions($curl);

        $response     = curl_exec($curl);
        $requestState = curl_getinfo($curl);

        if ($requestState['http_code'] != 200 && $requestState['http_code'] != 204) {
            $this->handleHttpError($requestState['http_code'], $response);
        }

        return $response;
    }

    /**
     * Setup standard curl options
     *
     * @param resource $curl
     */
    protected function setupStandardCurlOptions($curl)
    {
        curl_setopt($curl, CURLOPT_USERAGENT, 'mailosaur-php/8.0.0');
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($curl, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_USERPWD, $this->client->getApiKey() . ':');
    }

    /**
     * Handle HTTP errors
     *
     * @param int $httpCode
     * @param string $response
     * @throws MailosaurException
     */
    protected function handleHttpError($httpCode, $response)
    {
        $message = '';
        switch ($httpCode) {
            case 400:
                try {
                    $json = json_decode($response);
                    foreach ($json->{'errors'} as &$err) {
                        $message .= '(' . $err->field . ') ' . $err->detail[0]->description . '\r\n';
                    }
                } catch (Exception $ex) {
                    $message = 'Request had one or more invalid parameters.';
                }
                throw new MailosaurException($message, 'invalid_request', $httpCode, $response);
            case 401:
                throw new MailosaurException('Authentication failed, check your API key.', 'authentication_error', $httpCode, $response);
            case 403:
                throw new MailosaurException('Insufficient permission to perform that task.', 'permission_error', $httpCode, $response);
            case 404:
                throw new MailosaurException('Not found, check input parameters.', 'invalid_request', $httpCode, $response);
            case 410:
                throw new MailosaurException('Permanently expired or deleted.', 'gone', $httpCode, $response);
            default:
                throw new MailosaurException('An API error occurred, see httpResponse for further information.', 'api_error', $httpCode, $response);
        }
    }

    /**
     * Milliseconds to wait before the next poll, from an x-ms-delay header such as "1000,2000,3000"
     *
     * @param string|null $header    x-ms-delay header value, or null when the response had none
     * @param int         $pollCount number of polls already made
     *
     * @return int
     */
    protected function pollDelay($header, $pollCount)
    {
        $delays = array_map('trim', explode(',', (string) $header));
        $delay = $delays[min($pollCount, count($delays) - 1)];

        // Digits too large for an int add up to a float
        if (preg_match('/^[0-9]+$/D', $delay) && is_int($delay + 0)) {
            return (int) $delay;
        }

        return 1000;
    }

    /**
     * Forwards to usleep, so tests can replace it
     *
     * @param int $microseconds
     */
    protected function usleep($microseconds)
    {
        usleep($microseconds);
    }

    /**
     * Forwards to microtime, so tests can replace it
     *
     * @return float Current Unix time in seconds
     */
    protected function microtime()
    {
        return microtime(true);
    }
}
