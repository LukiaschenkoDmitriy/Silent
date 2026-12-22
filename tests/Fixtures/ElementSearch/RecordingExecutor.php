<?php declare(strict_types=1);

namespace Tests\Fixtures\ElementSearch;

use Silent\Core\Command\W3C\W3CCommandInterface;
use Silent\Core\HttpExecutor\HttpExecutor;
use Silent\Core\HttpExecutor\HttpExecutorInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * An executor that sends nothing: it records the commands and answers with $answer(command),
 * an exception it returns is thrown. Reports what the request would be: method, url and body.
 */
final class RecordingExecutor implements HttpExecutorInterface
{
    /** @var list<W3CCommandInterface> */
    public array $commands = [];
    private HttpExecutor $real;

    /** @param \Closure(W3CCommandInterface): mixed $answer */
    public function __construct(private \Closure $answer)
    {
        $this->real = new HttpExecutor('http://localhost:1');
    }

    public function execute(W3CCommandInterface $command): mixed
    {
        $this->commands[] = $command;
        $answer = ($this->answer)($command);
        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return $answer;
    }

    /** @return list<string> "METHOD url" of every command */
    public function requests(): array
    {
        return array_map(static fn (W3CCommandInterface $c): string => $c->method() . ' ' . $c->url(), $this->commands);
    }

    public function getClient(): HttpClientInterface
    {
        return $this->real->getClient();
    }

    public function serializer(): Serializer
    {
        return $this->real->serializer();
    }

    public function normalizers(): array
    {
        return $this->real->normalizers();
    }

    public function encoders(): array
    {
        return $this->real->encoders();
    }

    public function setEventDispatcher(EventDispatcherInterface $dispatcher): void
    {
    }

    public function getValidator(): ValidatorInterface
    {
        return $this->real->getValidator();
    }
}
