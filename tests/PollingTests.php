<?php

namespace MailosaurTest;

use Mailosaur\MailosaurClient;
use Mailosaur\Models\MailosaurException;
use Mailosaur\Models\SearchCriteria;
use Mailosaur\Operations\Files;
use Mailosaur\Operations\Messages;
use PHPUnit\Framework\Assert;

class PollingTests extends \PHPUnit\Framework\TestCase
{
    const IMAGE = "\x89PNG\r\n\x1a\n";

    public function testSearchWaits1000MsWhenThereIsNoDelayHeader()
    {
        $messages = new ScriptedMessages([self::noMatch(), self::oneMatch()]);

        $result = $this->search($messages, 60000);

        $this->assertSame([1000], $messages->waits);
        $this->assertSame(2, $messages->requests);
        $this->assertSame(['match'], array_column($result->items, 'id'));
    }

    public function testSearchUsesEachListedDelayInTurnThenRepeatsTheLast()
    {
        $delay = '1000,2000,3000';
        $messages = new ScriptedMessages(array_merge(array_fill(0, 4, self::noMatch($delay)), [self::oneMatch($delay)]));

        $result = $this->search($messages, 60000);

        $this->assertSame([1000, 2000, 3000, 3000], $messages->waits);
        $this->assertSame(5, $messages->requests);
        $this->assertSame(['match'], array_column($result->items, 'id'));
    }

    public function testSearchTreatsADelayThatIsNotANumberAs1000Ms()
    {
        $delay = 'abc,,+500,-500,1500';
        $messages = new ScriptedMessages(array_merge(array_fill(0, 5, self::noMatch($delay)), [self::oneMatch($delay)]));

        $result = $this->search($messages, 60000);

        $this->assertSame([1000, 1000, 1000, 1000, 1500], $messages->waits);
        $this->assertSame(6, $messages->requests);
        $this->assertSame(['match'], array_column($result->items, 'id'));
    }

    public function testSearchReadsTheDelayFromTheLatestResponse()
    {
        $messages = new ScriptedMessages([self::noMatch('500'), self::noMatch('1500'), self::oneMatch()]);

        $result = $this->search($messages, 60000);

        $this->assertSame([500, 1500], $messages->waits);
        $this->assertSame(3, $messages->requests);
        $this->assertSame(['match'], array_column($result->items, 'id'));
    }

    public function testSearchThrowsATimeoutErrorWhenNothingMatchesInTime()
    {
        // 700 + 1500 would pass the 2000 ms timeout, so polling stops. Counting elapsed time in whole seconds,
        // or checking only after the timeout has passed, would wait again.
        $messages = new ScriptedMessages([self::noMatch('700,1500')]);

        $error = $this->catchError(function () use ($messages) {
            $this->search($messages, 2000);
        });

        $this->assertSame([700], $messages->waits);
        $this->assertSame(2, $messages->requests);
        $this->assertSame('search_timeout', $error->errorType);
    }

    public function testPreviewWaits1000MsWhenThereIsNoDelayHeader()
    {
        $files = new ScriptedFiles([self::pending(), self::ready()]);

        $image = $files->getPreview('preview-id');

        $this->assertSame([1000], $files->waits);
        $this->assertSame(2, $files->requests);
        $this->assertSame(self::IMAGE, $image);
    }

    public function testPreviewUsesEachListedDelayInTurnThenRepeatsTheLast()
    {
        $delay = '1000,2000,3000';
        $files = new ScriptedFiles(array_merge(array_fill(0, 4, self::pending($delay)), [self::ready($delay)]));

        $image = $files->getPreview('preview-id');

        $this->assertSame([1000, 2000, 3000, 3000], $files->waits);
        $this->assertSame(5, $files->requests);
        $this->assertSame(self::IMAGE, $image);
    }

    public function testPreviewReadsTheDelayFromTheLatestResponse()
    {
        $files = new ScriptedFiles([self::pending('500'), self::pending('1500'), self::ready()]);

        $image = $files->getPreview('preview-id');

        $this->assertSame([500, 1500], $files->waits);
        $this->assertSame(3, $files->requests);
        $this->assertSame(self::IMAGE, $image);
    }

    public function testPreviewThrowsATimeoutErrorWhenThePreviewIsNotReadyInTime()
    {
        // 60700 + 59500 would pass the 120 s preview timeout, so polling stops. Counting elapsed time in whole
        // seconds, or checking only after the timeout has passed, would wait again.
        $files = new ScriptedFiles([self::pending('60700,59500')]);

        $error = $this->catchError(function () use ($files) {
            $files->getPreview('preview-id');
        });

        $this->assertSame([60700], $files->waits);
        $this->assertSame(2, $files->requests);
        $this->assertSame('preview_timeout', $error->errorType);
    }

    private static function noMatch($delay = null)
    {
        return [200, '{"items":[]}', $delay];
    }

    private static function oneMatch($delay = null)
    {
        return [200, '{"items":[{"id":"match"}]}', $delay];
    }

    private static function pending($delay = null)
    {
        return [202, '', $delay];
    }

    private static function ready($delay = null)
    {
        return [200, self::IMAGE, $delay];
    }

    private function search(Messages $messages, $timeout)
    {
        return $messages->search('abcd1234', new SearchCriteria(), 0, 50, $timeout);
    }

    private function catchError(callable $call)
    {
        try {
            $call();
        } catch (MailosaurException $error) {
            return $error;
        }

        $this->fail('Expected a MailosaurException');
    }
}

/**
 * Replays scripted [status, body, x-ms-delay] responses, repeating the last one.
 * Sleeps are recorded in milliseconds and move a fake clock forward instead of waiting.
 */
trait ScriptedPolling
{
    public $waits = [];
    public $requests = 0;
    private $clock = 0;
    private $responses;

    public function __construct(array $responses)
    {
        parent::__construct(new MailosaurClient('placeholder-api-key'));
        $this->responses = $responses;
    }

    protected function usleep($microseconds)
    {
        $milliseconds = $microseconds / 1000;
        $this->waits[] = $milliseconds;
        $this->clock += $milliseconds;
    }

    protected function microtime()
    {
        return $this->clock / 1000;
    }

    private function respond(callable $headerFunction)
    {
        $this->requests++;

        if ($this->requests > 20) {
            Assert::fail('Polling made more than 20 requests without stopping');
        }

        list($status, $body, $delay) = $this->responses[min($this->requests, count($this->responses)) - 1];

        if ($delay !== null) {
            $headerFunction(null, 'x-ms-delay: ' . $delay . "\r\n");
        }

        return [$status, $body];
    }
}

class ScriptedMessages extends Messages
{
    use ScriptedPolling;

    protected function request($path, array $options = array())
    {
        list(, $body) = $this->respond($options[CURLOPT_HEADERFUNCTION]);

        return $body;
    }
}

class ScriptedFiles extends Files
{
    use ScriptedPolling;

    protected function requestPreview($path, callable $headerFunction)
    {
        return $this->respond($headerFunction);
    }
}
