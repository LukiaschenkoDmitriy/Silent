<?php declare(strict_types=1);

namespace Silent\Core\WebDriver\Connection;

use Silent\Core\DTO\Session\Session;
use Silent\Core\HttpExecutor\HttpExecutorInterface;
use Silent\Core\Project;
use Silent\Core\Session\OwnedSessions;

/**
 * Sessions straight from the Selenium grid (its /status); which Setup created which session is kept
 * in <project>/var/sessions.json. For a project without a database.
 */
class WebDriverConnection extends AbstractWebDriverConnection
{
    private ?OwnedSessions $owned;

    public function __construct(string $hub, ?OwnedSessions $owned = null, ?HttpExecutorInterface $executor = null)
    {
        parent::__construct($hub, $executor);
        $this->owned = $owned;
    }

    public function sessions(): array
    {
        $owners = $this->owned()->owners($this->hub);
        $project = Project::key();

        return array_map(static fn (SessionInfo $info): SessionInfo => isset($owners[$info->id()])
            ? new SessionInfo($info->session, $info->node, $info->start, $owners[$info->id()], $project)
            : $info, $this->gridSessions());
    }

    public function ownedBy(string $owner): ?SessionInfo
    {
        $id = $this->owned()->get($owner, $this->hub);
        if ($id === null) {
            return null;
        }
        foreach ($this->gridSessions() as $info) {
            if ($info->id() === $id) {
                return new SessionInfo($info->session, $info->node, $info->start, $owner, Project::key());
            }
        }

        return null;
    }

    public function own(string $owner): void
    {
        $this->owned()->set($owner, $this->hub, (string) $this->getSession()->sessionId);
    }

    public function ownedSessions(): OwnedSessions
    {
        return $this->owned();
    }

    protected function record(Session $session): void
    {
        // nothing to keep until a Setup owns it: the grid knows its sessions
    }

    protected function forget(string $sessionId): void
    {
        $this->owned()->forgetSession($sessionId);
    }

    private function owned(): OwnedSessions
    {
        // the project dir may be set after the connection (Setup::boot())
        return $this->owned ??= new OwnedSessions(Project::varDir() . '/sessions.json');
    }
}
