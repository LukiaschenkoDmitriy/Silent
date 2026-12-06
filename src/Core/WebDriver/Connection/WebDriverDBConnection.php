<?php declare(strict_types=1);

namespace Silent\Core\WebDriver\Connection;

use Silent\Core\DTO\Session\Capabilities as SessionCapabilities;
use Silent\Core\DTO\Session\Session;
use Silent\Core\HttpExecutor\HttpExecutorInterface;
use Silent\Core\Project;
use Silent\Core\Session\OwnedSessions;
use Silent\Core\Session\SessionStore;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;

/**
 * Sessions from the sessions table of the database (SessionStore), kept in step with the grid:
 *
 *   - a session it creates is added with its capabilities, a session it closes is removed
 *   - every read checks the grid: a session closed elsewhere (another program, the grid's timeout)
 *     leaves the table, a session another program opened comes in without an owner
 *
 * The session a Setup recorded in var/sessions.json before the project had a database moves into the
 * table the first time the Setup asks for it.
 */
class WebDriverDBConnection extends AbstractWebDriverConnection
{
    public function __construct(
        string $hub,
        private readonly SessionStore $store,
        ?HttpExecutorInterface $executor = null,
        private ?OwnedSessions $legacy = null,
    ) {
        parent::__construct($hub, $executor);
    }

    public function store(): SessionStore
    {
        return $this->store;
    }

    /** The table in step with the grid: what sessions() returns */
    public function sessions(): array
    {
        return $this->sync();
    }

    /** @return list<SessionInfo> the open sessions of the hub, from the table after it is brought in step */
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
        $project = Project::key();
        $row = $this->store->owned($project, $this->hub, $owner);
        if ($row !== null) {
            if ($this->openOnGrid($row['id'])) {
                return $this->info($row);
            }
            $this->store->remove($row['id']);

            return null;
        }

        return $this->importLegacy($owner, $project);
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
        $this->legacy()->forgetSession($sessionId);
    }

    /** The session of $owner in var/sessions.json, while open: moved into the table */
    private function importLegacy(string $owner, string $project): ?SessionInfo
    {
        $id = $this->legacy()->get($owner, $this->hub);
        if ($id === null) {
            return null;
        }
        $this->legacy()->forget($owner, $this->hub);

        foreach ($this->gridSessions() as $info) {
            if ($info->id() !== $id) {
                continue;
            }
            if (!$this->store->add($id, $this->hub, $this->normalize($info->session), $info->node, $info->start, $project, $owner)) {
                $this->store->setOwner($id, $project, $this->hub, $owner);
            }

            return new SessionInfo($info->session, $info->node, $info->start, $owner, $project);
        }

        return null;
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

    private function legacy(): OwnedSessions
    {
        return $this->legacy ??= new OwnedSessions(Project::varDir() . '/sessions.json');
    }
}
