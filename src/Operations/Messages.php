<?php

namespace Mailosaur\Operations;

use Mailosaur\Models\MailosaurException;
use Mailosaur\Models\Message;
use Mailosaur\Models\MessageListResult;
use Mailosaur\Models\SearchCriteria;
use Mailosaur\Models\MessageCreateOptions;
use Mailosaur\Models\MessageForwardOptions;
use Mailosaur\Models\MessageReplyOptions;
use Mailosaur\Models\PreviewRequestOptions;
use Mailosaur\Models\PreviewListResult;

/**
 * Operations for finding, retrieving, creating, forwarding, replying to, and deleting the
 * email and SMS messages received by your Mailosaur inboxes (servers). Accessed via `client->messages`.
 */
class Messages extends AOperation
{
    /**
     * <strong>Retrieve a message using search criteria.</strong>
     * <p>Waits for a message to be found, returning as soon as a message matching the specified
     * search criteria is found. This is the most efficient method of looking up a message,
     * therefore we recommend using it wherever possible.</p>
     *
     * @param string         $server         The identifier of the inbox (server) hosting the message.
     * @param SearchCriteria $searchCriteria The search criteria to use in order to find a match.
     * @param int            $timeout        Specify how long to wait for a matching result (in milliseconds).
     * @param \DateTime      $receivedAfter  Limits results to only messages received after this date/time.
     * @param string         $dir            Optionally limits results based on the direction (`Sent` or
     *                                       `Received`), with the default being `Received`.
     *
     * @return Message The first message matching the criteria.
     * @throws MailosaurException With error type `no_messages_found` if no matching message exists, or
     *                            `search_timeout` if no matching message arrives before the timeout elapses.
     * @see     https://mailosaur.com/docs/api/#operation/Messages_Get Retrieve a message docs
     * @example https://mailosaur.com/docs/api/#operation/Messages_Get
     */
    public function get($server, SearchCriteria $searchCriteria, $timeout = 10000, \DateTime $receivedAfter = null, $dir = null)
    {
        if (strlen($server) != 8) {
            throw new MailosaurException('Must provide a valid Server ID.', 'invalid_request');
        }

        # Defaults receivedAfter to 1h
        if ($receivedAfter == null) {
            $datetime = new \DateTime();
            $datetime->sub(new \DateInterval('PT1H'));
        }

        $result = $this->search($server, $searchCriteria, 0, 1, $timeout, $receivedAfter, true, $dir);
        return $this->getById($result->items[0]->id);
    }

    /**
     * <strong>Retrieves the detail for a single email message.</strong>
     * <p>Must be used in conjunction with either `all` or `search` in order to get the unique
     * identifier for the required message. Simply supply the unique identifier for the required message.</p>
     *
     * @param string $id The unique identifier of the message to be retrieved.
     *
     * @return Message The full message.
     * @throws MailosaurException
     * @see     https://mailosaur.com/docs/api/#operation/Messages_Get Retrieve a message by ID docs
     * @example https://mailosaur.com/docs/api/#operation/Messages_Get
     */
    public function getById($id)
    {
        $message = $this->request('api/messages/' . urlencode($id));
        $message = json_decode($message);

        return new Message($message);
    }

    /**
     * <strong>Permanently deletes a message.</strong>
     * <p>This operation cannot be undone. Also deletes any attachments related to the message.</p>
     *
     * @param string $id The identifier of the message to be deleted.
     *
     * @return void
     * @throws MailosaurException
     * @see     https://mailosaur.com/docs/api/#operation/Messages_Delete Delete a message docs
     * @example https://mailosaur.com/docs/api/#operation/Messages_Delete
     */
    public function delete($id)
    {
        $this->request('api/messages/' . urlencode($id), array(CURLOPT_CUSTOMREQUEST => 'DELETE'));
    }

    /**
     * <strong>List all messages</strong>
     * <p>Returns a list of your messages in summary form. The summaries are returned sorted by
     * received date, with the most recently-received messages appearing first.</p>
     *
     * @param string    $server        The identifier of the inbox (server) hosting the messages.
     * @param int       $page          Used in conjunction with itemsPerPage to support pagination.
     * @param int       $itemsPerPage  A limit on the number of results to be returned per page.
     *                                 Can be set between 1 and 1000 items, the default is 50.
     * @param \DateTime $receivedAfter Limits results to only messages received after this date/time.
     * @param string    $dir           Optionally limits results based on the direction (`Sent` or
     *                                 `Received`), with the default being `Received`.
     *
     * @return MessageListResult The message summaries.
     * @throws MailosaurException
     * @see     https://mailosaur.com/docs/api/#operation/Messages_List List all messages
     * @example https://mailosaur.com/docs/api/#operation/Messages_List
     */
    public function all($server, $page = 0, $itemsPerPage = 50, \DateTime $receivedAfter = null, $dir = null)
    {
        $path = 'api/messages?' . http_build_query(array(
            'server' => $server,
            'page' => $page,
            'itemsPerPage' => $itemsPerPage,
            'receivedAfter' => ($receivedAfter != null) ? $receivedAfter->format(\DateTime::ATOM) : null,
            'dir' => ($dir != null) ? $dir : null
        ));

        $messagesResponse = $this->request($path);

        $messagesResponse = json_decode($messagesResponse);

        return new MessageListResult($messagesResponse);
    }

    /**
     * <strong>Delete all messages</strong>
     * <p>Permanently deletes all messages within an inbox (server). This operation cannot be undone.</p>
     *
     * @param string $server The identifier of the inbox (server) to be emptied.
     *
     * @return void
     * @throws MailosaurException
     * @see     https://mailosaur.com/docs/api/#operation/Messages_DeleteAll Delete all messages
     * @example https://mailosaur.com/docs/api/#operation/Messages_DeleteAll
     */
    public function deleteAll($server)
    {
        $this->request('api/messages?server=' . urlencode($server), array(CURLOPT_CUSTOMREQUEST => 'DELETE'));
    }

    /**
     * <strong>Search for messages</strong>
     * <p>Returns a list of messages matching the specified search criteria, in summary form.
     * The messages are returned sorted by received date, with the most recently-received messages appearing first.</p>
     *
     * @param string         $server         The identifier of the inbox (server) hosting the messages.
     * @param SearchCriteria $searchCriteria Search criteria
     * @param int            $page           Used in conjunction with itemsPerPage to support pagination.
     * @param int            $itemsPerPage   A limit on the number of results to be returned per page.
     *                                       Can be set between 1 and 1000 items, the default is 50.
     * @param int            $timeout        Specify how long to wait for a matching result (in milliseconds).
     * @param \DateTime      $receivedAfter  Limits results to only messages received after this date/time.
     * @param bool           $errorOnTimeout When set to false, an error will not be throw if timeout is reached
     *                                       (default: true).
     * @param string $dir                    Optionally limits results based on the direction (`Sent` or
     *                                       `Received`), with the default being `Received`.
     *
     * @return MessageListResult The matching message summaries.
     * @throws MailosaurException With error type `search_timeout` if no matching message is found before the
     *                            timeout elapses, unless `$errorOnTimeout` is set to false.
     */
    public function search($server, SearchCriteria $searchCriteria, $page = 0, $itemsPerPage = 50, $timeout = null, \DateTime $receivedAfter = null, $errorOnTimeout = true, $dir = null)
    {
        $payload = $searchCriteria->toJsonString();

        $path = 'api/messages/search?' . http_build_query(array(
            'server' => $server,
            'page' => $page,
            'itemsPerPage' => $itemsPerPage,
            'receivedAfter' => ($receivedAfter != null) ? $receivedAfter->format(\DateTime::ATOM) : null,
            'dir' => ($dir != null) ? $dir : null
        ));

        $pollCount = 0;
        $startTime = round(microtime(true) * 1000);

        while (true) {
            $headers = [];
            $messagesResponse = $this->request(
                $path,
                array(
                    CURLOPT_URL           => $this->client->getBaseUri() . $path,
                    CURLOPT_CUSTOMREQUEST => 'POST',
                    CURLOPT_POSTFIELDS    => $payload,
                    CURLOPT_HTTPHEADER    => array('Content-Type:application/json', 'Content-Length: ' . strlen($payload)),
                    CURLOPT_HEADERFUNCTION => function($curl, $header) use (&$headers)
                    {
                        $len = strlen($header);
                        $header = explode(':', $header, 2);
                        if (count($header) < 2) // ignore invalid headers
                        return $len;
            
                        $headers[strtolower(trim($header[0]))][] = trim($header[1]);
            
                        return $len;
                    }
                )
            );

            $messagesResponse = json_decode($messagesResponse);
            $result = new MessageListResult($messagesResponse);

            if ($timeout == null || $timeout == 0 || count($result->items) != 0) {
                return $result;
            }

            $delayPattern = isset($headers['x-ms-delay']) ?
                array_map('intval', explode(',', $headers['x-ms-delay'][0] ?: '1000'))
                : array(1000);

            $delay = $pollCount >= count($delayPattern) ?
                $delayPattern[count($delayPattern) - 1] :
                $delayPattern[$pollCount];

            $delay = max($delay, 1000);

            $pollCount++;

            // Stop if timeout will be exceeded
            if ((round(microtime(true) * 1000) - $startTime) + $delay > $timeout) {
                if ($errorOnTimeout == false) {
                    return $result;
                }

                throw new MailosaurException("No matching messages found in time. By default, only messages received in the last hour are checked (use receivedAfter to override this). The search criteria used for this query was [".$payload."] which timed out after ".$timeout."ms", "search_timeout");
            }

            usleep($delay * 1000);
        }
    }

    /**
     * <strong>Create a message</strong>
     * <p>Creates a new message that can be sent to a verified email address. This is
     * useful in scenarios where you want an email to trigger a workflow in your
     * product.</p>
     *
     * @param string               $server               The unique identifier of the required inbox (server).
     * @param MessageCreateOptions $messageCreateOptions Options to use when creating a new message.
     *
     * @return \Mailosaur\Models\Message The newly-created message.
     * @throws \Mailosaur\Models\MailosaurException
     * @see     https://mailosaur.com/docs/api/#operation/Messages_Create Create a message
     * @example https://mailosaur.com/docs/api/#operation/Messages_Create
     */
    public function create($server, MessageCreateOptions $messageCreateOptions)
    {
        $path = 'api/messages?' . http_build_query(array(
            'server' => $server
        ));

        $payload = $messageCreateOptions->toJsonString();

        $response = $this->request(
            $path,
            array(
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS    => $payload,
                CURLOPT_HTTPHEADER    => array('Content-Type:application/json', 'Content-Length: ' . strlen($payload))
            )
        );

        $response = json_decode($response);

        return new Message($response);
    }

    /**
     * <strong>Forward an email</strong>
     * <p>Forwards the specified email to a verified email address. This is useful for simulating
     * a user forwarding one of your email messages.</p>
     *
     * @param string                $id                    The unique identifier of the message to be forwarded.
     * @param MessageForwardOptions $messageForwardOptions Options to use when forwarding a message.
     *
     * @return \Mailosaur\Models\Message The forwarded message.
     * @throws \Mailosaur\Models\MailosaurException
     * @see     https://mailosaur.com/docs/api/#operation/Messages_Forward Forward an email
     * @example https://mailosaur.com/docs/api/#operation/Messages_Forward
     */
    public function forward($id, MessageForwardOptions $messageForwardOptions)
    {
        $payload = $messageForwardOptions->toJsonString();

        $response = $this->request(
            'api/messages/' . $id . '/forward',
            array(
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS    => $payload,
                CURLOPT_HTTPHEADER    => array('Content-Type:application/json', 'Content-Length: ' . strlen($payload))
            )
        );

        $response = json_decode($response);

        return new Message($response);
    }

    /**
     * <strong>Reply to an email</strong>
     * <p>Sends a reply to the specified message. This is useful for when
     * simulating a user replying to one of your email or SMS messages.</p>
     *
     * @param string              $id                  The unique identifier of the message to be replied to.
     * @param MessageReplyOptions $messageReplyOptions Options to use when replying to a message.
     *
     * @return \Mailosaur\Models\Message The reply message.
     * @throws \Mailosaur\Models\MailosaurException
     * @see     https://mailosaur.com/docs/api/#operation/Messages_Reply Reply to an email
     * @example https://mailosaur.com/docs/api/#operation/Messages_Reply
     */
    public function reply($id, MessageReplyOptions $messageReplyOptions)
    {
        $payload = $messageReplyOptions->toJsonString();

        $response = $this->request(
            'api/messages/' . $id . '/reply',
            array(
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS    => $payload,
                CURLOPT_HTTPHEADER    => array('Content-Type:application/json', 'Content-Length: ' . strlen($payload))
            )
        );

        $response = json_decode($response);

        return new Message($response);
    }

    /**
     * <strong>Generate email previews</strong>
     * <p>Generates screenshots of an email rendered in the specified email clients.</p>
     *
     * @param string                $id      The identifier of the email to preview.
     * @param PreviewRequestOptions $options The options with which to generate previews.
     *
     * @return \Mailosaur\Models\PreviewListResult The generated previews.
     * @throws \Mailosaur\Models\MailosaurException
     */
    public function generatePreviews($id, PreviewRequestOptions $options)
    {
        $payload = $options->toJsonString();

        $response = $this->request(
            'api/messages/' . $id . '/screenshots',
            array(
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS    => $payload,
                CURLOPT_HTTPHEADER    => array('Content-Type:application/json', 'Content-Length: ' . strlen($payload))
            )
        );

        $response = json_decode($response);

        return new PreviewListResult($response);
    }
}
