<?php declare(strict_types=1);

namespace Silent\Core\WebDriver\Connection;

use Silent\Core\DTO\Session\SessionCapabilities;
use Silent\Core\DTO\Session\Session;
use Silent\Core\HttpExecutor\HttpExecutorInterface;
use Silent\Core\Project;
use Silent\Core\Session\SessionStore;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;

/**
 * Sessions from the sessions table of the database (SessionStore), kept in step with the grid:
 *
 *   - a session it creates is added with its capabilities, a session it closes is removed
 *   - every read checks the grid: a session closed elsewhere (another program, the grid's timeout)
 *     leaves the table, a session another program opened comes in without an owner
 */
class WebDriverDBConnection extends AbstractWebDriverConnection
{
    public function __construct(
        string $hub,
        private readonly SessionStore $store,
        ?HttpExecutorInterface $executor = null,
    ) {
        parent::__construct($hub, $executor);
    }

    public function store(): SessionStore
    {
        return $this->store;
    }

    /** Those seen from the space of the project (Project::sees()): the sessions of another are not there for it */
    public function sessions(): array
    {
        return array_values(array_filter($this->sync(), static fn (SessionInfo $info): bool => Project::sees($info->project)));
    }

    /** @return list<SessionInfo> every open session of the hub, of all spaces, from the table after it is brought in step */
    public function sync(): array
    {
        $grid = [];
        foreach ($this->gridSessions() as $info) {
            $grid[$info->id()] = $info;
        }

        $rows = [];
        foreach ($this->store->all($this->hub) as $row) {
            if (!isset($grid[$row['id']])) {
                $this->store->remove($row['id']);
                continue;
            }
            $rows[$row['id']] = $row;
        }

        $sessions = [];
        foreach ($grid as $id => $info) {
            $row = $rows[$id] ?? null;
            if ($row === null) {
                $this->store->add($id, $this->hub, $this->normalize($info->session), $info->node, $info->start);
                $row = $this->store->get($id);
            } elseif ($row['node'] !== $info->node || $row['started_at'] != $info->start) {
                $this->store->synced($id, $info->node, $info->start);
                $row = ['node' => $info->node, 'started_at' => $info->start] + $row;
            }
            $sessions[] = $row !== null ? $this->info($row) : $info;
        }

        return $sessions;
    }

    public function ownedBy(string $owner): ?SessionInfo
    {
        $row = $this->store->owned(Project::key(), $this->hub, $owner);
        if ($row === null) {
            return null;
        }
        if ($this->openOnGrid($row['id'])) {
            return $this->info($row);
        }
        // closed elsewhere
        $this->store->remove($row['id']);

        return null;
    }

    public function own(string $owner): void
    {
        $this->store->setOwner((string) $this->getSession()->sessionId, Project::key(), $this->hub, $owner);
    }

    protected function record(Session $session): void
    {
        $this->store->add((string) $session->sessionId, $this->hub, $this->normalize($session), project: Project::key());
    }

    protected function forget(string $sessionId): void
    {
        $this->store->remove($sessionId);
    }

    /** @param array<string, mixed> $row */
    private function info(array $row): SessionInfo
    {
        /** @var SessionCapabilities $capabilities */
        $capabilities = $this->executor->serializer()->denormalize($row['capabilities'], SessionCapabilities::class, 'json');

        return new SessionInfo(
            new Session($capabilities, $row['id'], $row['started_at']?->format(\DateTimeInterface::RFC3339_EXTENDED), $row['node']),
            $row['node'],
            $row['started_at'],
            $row['owner'],
            $row['project'],
        );
    }

    /** @return array<string, mixed> */
    private function normalize(Session $session): array
    {
        $capabilities = $this->executor->serializer()->normalize($session->capabilities, 'json', [
            AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
        ]);

        return is_array($capabilities) ? $capabilities : [];
    }
}
