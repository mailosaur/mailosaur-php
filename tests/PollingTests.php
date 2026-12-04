<?php

namespace MailosaurTest;

use Mailosaur\MailosaurClient;
use Mailosaur\Models\MailosaurException;
use Mailosaur\Models\SearchCriteria;
use Mailosaur\Operations\Files;
use Mailosaur\Operations\Messages;

class PollingTests extends \PHPUnit\Framework\TestCase
{
    const NO_MATCH = [200, '{"items":[]}'];
    const MATCH = [200, '{"items":[{"id":"match"}]}'];
    const IMAGE = "\x89PNG\r\n\x1a\n";
    const PENDING = [202, ''];
    const READY = [200, self::IMAGE];

    public function testSearchWaits1000MsWhenThereIsNoDelayHeader()
    {
        $messages = new ScriptedMessages(null, [self::NO_MATCH, self::MATCH]);

        $result = $this->search($messages, 60000);

        $this->assertSame([1000], $messages->waits);
        $this->assertSame(2, $messages->requests);
        $this->assertSame(['match'], array_column($result->items, 'id'));
    }

    public function testSearchWaitsASubSecondDelayAsGiven()
    {
        $messages = new ScriptedMessages('500', [self::NO_MATCH, self::MATCH]);

        $result = $this->search($messages, 60000);

        $this->assertSame([500], $messages->waits);
        $this->assertSame(2, $messages->requests);
        $this->assertSame(['match'], array_column($result->items, 'id'));
    }

    public function testSearchWaitsADelayOverOneSecondAsGiven()
    {
        $messages = new ScriptedMessages('1500', [self::NO_MATCH, self::MATCH]);

        $result = $this->search($messages, 60000);

        $this->assertSame([1500], $messages->waits);
        $this->assertSame(2, $messages->requests);
        $this->assertSame(['match'], array_column($result->items, 'id'));
    }

    public function testSearchUsesEachListedDelayInTurnThenRepeatsTheLast()
    {
        $messages = new ScriptedMessages('1000,2000,3000', [self::NO_MATCH, self::NO_MATCH, self::NO_MATCH, self::NO_MATCH, self::MATCH]);

        $result = $this->search($messages, 60000);

        $this->assertSame([1000, 2000, 3000, 3000], $messages->waits);
        $this->assertSame(5, $messages->requests);
        $this->assertSame(['match'], array_column($result->items, 'id'));
    }

    public function testSearchStopsBeforeAWaitThatWouldPassTheTimeout()
    {
        $messages = new ScriptedMessages('1000,2000,3000', [self::NO_MATCH]);

        $result = $this->search($messages, 5000, false);

        $this->assertSame([1000, 2000], $messages->waits);
        $this->assertSame(3, $messages->requests);
        $this->assertSame([], $result->items);
    }

    public function testSearchThrowsATimeoutErrorWhenNothingMatchesInTime()
    {
        $messages = new ScriptedMessages('1000,2000,3000', [self::NO_MATCH]);

        $error = $this->catchError(function () use ($messages) {
            $this->search($messages, 5000);
        });

        $this->assertSame([1000, 2000], $messages->waits);
        $this->assertSame(3, $messages->requests);
        $this->assertSame('search_timeout', $error->errorType);
    }

    public function testSearchTreatsADelayThatIsNotANumberAs1000Ms()
    {
        $messages = new ScriptedMessages('abc,,1500', [self::NO_MATCH, self::NO_MATCH, self::NO_MATCH, self::MATCH]);

        $result = $this->search($messages, 60000);

        $this->assertSame([1000, 1000, 1500], $messages->waits);
        $this->assertSame(4, $messages->requests);
        $this->assertSame(['match'], array_column($result->items, 'id'));
    }

    public function testSearchStillWaitsWhenTheWaitEndsExactlyAtTheTimeout()
    {
        $messages = new ScriptedMessages('1000,2000,3000', [self::NO_MATCH]);

        $result = $this->search($messages, 6000, false);

        $this->assertSame([1000, 2000, 3000], $messages->waits);
        $this->assertSame(4, $messages->requests);
        $this->assertSame([], $result->items);
    }

    public function testPreviewWaits1000MsWhenThereIsNoDelayHeader()
    {
        $files = new ScriptedFiles(null, [self::PENDING, self::READY]);

        $image = $files->getPreview('preview-id');

        $this->assertSame([1000], $files->waits);
        $this->assertSame(2, $files->requests);
        $this->assertSame(self::IMAGE, $image);
    }

    public function testPreviewWaitsASubSecondDelayAsGiven()
    {
        $files = new ScriptedFiles('500', [self::PENDING, self::READY]);

        $image = $files->getPreview('preview-id');

        $this->assertSame([500], $files->waits);
        $this->assertSame(2, $files->requests);
        $this->assertSame(self::IMAGE, $image);
    }

    public function testPreviewWaitsADelayOverOneSecondAsGiven()
    {
        $files = new ScriptedFiles('1500', [self::PENDING, self::READY]);

        $image = $files->getPreview('preview-id');

        $this->assertSame([1500], $files->waits);
        $this->assertSame(2, $files->requests);
        $this->assertSame(self::IMAGE, $image);
    }

    public function testPreviewUsesEachListedDelayInTurnThenRepeatsTheLast()
    {
        $files = new ScriptedFiles('1000,2000,3000', [self::PENDING, self::PENDING, self::PENDING, self::PENDING, self::READY]);

        $image = $files->getPreview('preview-id');

        $this->assertSame([1000, 2000, 3000, 3000], $files->waits);
        $this->assertSame(5, $files->requests);
        $this->assertSame(self::IMAGE, $image);
    }

    public function testPreviewTreatsADelayThatIsNotANumberAs1000Ms()
    {
        $files = new ScriptedFiles('abc,,1500', [self::PENDING, self::PENDING, self::PENDING, self::READY]);

        $image = $files->getPreview('preview-id');

        $this->assertSame([1000, 1000, 1500], $files->waits);
        $this->assertSame(4, $files->requests);
        $this->assertSame(self::IMAGE, $image);
    }

    public function testPreviewThrowsATimeoutErrorWhenThePreviewIsNotReadyInTime()
    {
        $files = new ScriptedFiles('60000', [self::PENDING]);

        $error = $this->catchError(function () use ($files) {
            $files->getPreview('preview-id');
        });

        $this->assertSame([60000, 60000], $files->waits);
        $this->assertSame(3, $files->requests);
        $this->assertSame('preview_timeout', $error->errorType);
    }

    private function search(Messages $messages, $timeout, $errorOnTimeout = true)
    {
        return $messages->search('abcd1234', new SearchCriteria(), 0, 50, $timeout, null, $errorOnTimeout);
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
 * Replays scripted responses, repeating the last one, each with the same x-ms-delay header.
 * Waits are recorded and advance a fake clock instead of sleeping.
 */
trait ScriptedPolling
{
    public $waits = [];
    public $requests = 0;
    private $clock = 0;
    private $header;
    private $responses;

    public function __construct($header, array $responses)
    {
        parent::__construct(new MailosaurClient('placeholder-api-key'));
        $this->header = $header;
        $this->responses = $responses;
    }

    protected function wait($milliseconds)
    {
        $this->waits[] = $milliseconds;
        $this->clock += $milliseconds;
    }

    protected function now()
    {
        return $this->clock;
    }

    private function respond(callable $headerFunction)
    {
        $response = $this->responses[min($this->requests, count($this->responses) - 1)];
        $this->requests++;

        if ($this->header !== null) {
            $headerFunction(null, 'x-ms-delay: ' . $this->header . "\r\n");
        }

        return $response;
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
