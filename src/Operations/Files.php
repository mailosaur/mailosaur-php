<?php

namespace Mailosaur\Operations;

use Mailosaur\Models\MailosaurException;

/**
 * Operations for downloading the raw content associated with a message — file attachments, the
 * full EML source of an email, and rendered email previews. Accessed via `client->files`.
 */
class Files extends AOperation
{
    /**
     * <strong>Download an attachment</strong>
     * <p>Downloads a single attachment.</p>
     *
     * @param string $id The identifier of the attachment to be downloaded.
     *
     * @return string The attachment's binary content.
     * @throws \Mailosaur\Models\MailosaurException
     * @see     https://mailosaur.com/docs/api/#operation/Files_GetAttachment Download an attachment documentation
     * @example https://mailosaur.com/docs/api/#operation/Files_GetAttachment
     */
    public function getAttachment($id)
    {
        return $this->request('api/files/attachments/' . urlencode($id));
    }

    /**
     * <strong>Download EML</strong>
     * <p>Downloads an EML file representing the specified email.<br />
     * Simply supply the unique identifier for the required email.</p>
     *
     * @param string $id The identifier of the email to be downloaded.
     *
     * @return string The raw EML content of the email.
     * @throws \Mailosaur\Models\MailosaurException
     * @see     https://mailosaur.com/docs/api/#operation/Files_GetEmail Download EML documentation
     * @example https://mailosaur.com/docs/api/#operation/Files_GetEmail
     */
    public function getEmail($id)
    {
        return $this->request('api/files/email/' . urlencode($id));
    }

    /**
     * <strong>Download an email preview</strong>
     * <p>Downloads a screenshot of your email rendered in a real email client. Simply supply the
     * unique identifier for the required preview.</p>
     *
     * @param string $id The identifier of the email preview to be downloaded.
     *
     * @return string The preview screenshot image content.
     * @throws \Mailosaur\Models\MailosaurException With error type `preview_timeout` if the preview is not
     *                                              generated within the time limit.
     */
    public function getPreview($id)
    {
        $timeout = 120000;
        $pollCount = 0;
        $startTime = round($this->microtime() * 1000);

        while (true) {
            $headers = [];
            $path = 'api/files/screenshots/' . urlencode($id);

            list($httpCode, $response) = $this->requestPreview($path, function($curl, $header) use (&$headers)
            {
                $len = strlen($header);
                $header = explode(':', $header, 2);
                if (count($header) < 2) // ignore invalid headers
                    return $len;

                $headers[strtolower(trim($header[0]))][] = trim($header[1]);

                return $len;
            });

            // Return if successful
            if ($httpCode == 200) {
                return $response;
            }

            // If not 202 (Accepted), handle error
            if ($httpCode != 202) {
                $this->handleHttpError($httpCode, $response);
            }

            $delay = $this->pollDelay($headers['x-ms-delay'][0] ?? null, $pollCount);
            $pollCount++;

            // Stop if timeout will be exceeded
            if ((round($this->microtime() * 1000) - $startTime) + $delay > $timeout) {
                throw new MailosaurException("An email preview was not generated in time. The email client may not be available, or the preview ID [" . $id . "] may be incorrect.", "preview_timeout");
            }

            $this->usleep($delay * 1000);
        }
    }

    /**
     * Request a preview without treating a 202 (still generating) as an error
     *
     * @param string   $path           api path
     * @param callable $headerFunction curl header callback
     *
     * @return array The HTTP status code and the response body
     */
    protected function requestPreview($path, callable $headerFunction)
    {
        $curl = curl_init($this->client->getBaseUri() . $path);

        $this->setupStandardCurlOptions($curl);
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, $headerFunction);

        $response = curl_exec($curl);

        return array(curl_getinfo($curl, CURLINFO_HTTP_CODE), $response);
    }
}
