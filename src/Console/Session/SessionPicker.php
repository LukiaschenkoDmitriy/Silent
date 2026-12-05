<?php declare(strict_types=1);

namespace Silent\Console\Session;

use Silent\Console\Support\SetupFinder;
use Silent\Core\Env\Env;
use Silent\Core\Session\SessionFactory;
use Silent\Core\WebDriver\WebDriver;
use Silent\Core\WebDriver\WebDriverInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The session a command works in, with the same options everywhere:
 *
 *   --session=<id>  an open session of the grid (an id prefix is enough)
 *   --existing      the first open session
 *   --new           a new session, created like the project does it: the capabilities of its Setup and
 *                   of the Setup's modules (FingerprintSync, ...), nothing run; --bare for plain Chrome
 *   none            interactive: pick an open session or a new one; otherwise a new one
 *
 *   SessionPicker::configure($this);                 // in configure()
 *   $webdriver = $this->sessions->pick($input, $input->isInteractive() ? $io : null); // in execute()
 *   if ($this->sessions->created()) ...              // close it when done
 */
final class SessionPicker
{
    private bool $created = false;

    public function __construct(private readonly GridSessions $grid) {}

    public static function configure(Command $command): void
    {
        $command
            ->addOption('session', 's', InputOption::VALUE_REQUIRED, 'Use this open session (id or id prefix)')
            ->addOption('existing', null, InputOption::VALUE_NONE, 'Use the first open session')
            ->addOption('new', null, InputOption::VALUE_NONE, 'Create a new session (as the Setup of the project would)')
            ->addOption('bare', null, InputOption::VALUE_NONE, 'A new session with plain Chrome capabilities, without the Setup and its modules')
            ->addOption('setup', null, InputOption::VALUE_REQUIRED, 'Setup class for a new session (default: the one in src/)')
            ->addOption('hub', null, InputOption::VALUE_REQUIRED, 'Hub URL (default: SILENT_HUB, else http://localhost:4444)')
            ->addOption('browser-version', 'b', InputOption::VALUE_REQUIRED, 'browserVersion of a new session (default: SILENT_BROWSER_VERSION)');
    }

    /** Whether the last pick() created the session */
    public function created(): bool
    {
        return $this->created;
    }

    public function pick(InputInterface $input, SymfonyStyle $io): WebDriverInterface
    {
        $this->created = false;
        $hub = GridSessions::hubUrl($input->getOption('hub'));
        WebDriver::setHub($hub);
        if ($input->getOption('hub') !== null) {
            Env::set(Env::HUB, $hub);
        }
        if ($input->getOption('browser-version') !== null) {
            Env::set(Env::BROWSER_VERSION, (string) $input->getOption('browser-version'));
        }

        if (($id = $input->getOption('session')) !== null) {
            return WebDriver::createFromSessionId((string) $id, $hub);
        }

        $open = $this->grid->list($hub);
        if ($input->getOption('existing')) {
            if ($open === []) {
                throw new \RuntimeException("No open session in $hub");
            }

            return WebDriver::createFromSessionId($open[0]['id'], $hub);
        }

        if (!$input->getOption('new') && !$input->getOption('bare') && $open !== [] && $input->isInteractive()) {
            $choices = ['new' => 'a new session'];
            foreach ($open as $session) {
                $choices[$session['id']] = sprintf('%s %s on %s, %s', $session['browser'], $session['version'], $session['node'], GridSessions::age($session['start']));
            }
            $picked = (string) $io->choice('Which session?', $choices, 'new');
            if ($picked !== 'new') {
                return WebDriver::createFromSessionId($picked, $hub);
            }
        }

        $webdriver = $this->create($input, $io);
        $this->created = true;

        return $webdriver;
    }

    private function create(InputInterface $input, SymfonyStyle $io): WebDriverInterface
    {
        $dir = getcwd() ?: '.';
        $setup = $input->getOption('setup');
        if ($input->getOption('bare') || ($setup === null && SetupFinder::find($dir) === [])) {
            $webdriver = (new SessionFactory())->create(SessionFactory::chromeCapabilities());
            $io->text(sprintf('New session <info>%s</info> (plain Chrome)', $webdriver->getSession()->sessionId));

            return $webdriver;
        }

        $class = SetupFinder::resolve($dir, $setup, $input->isInteractive() ? $io : null);
        $webdriver = $class::boot()->newSession();
        $io->text(sprintf('New session <info>%s</info> (%s)', $webdriver->getSession()->sessionId, $class));

        return $webdriver;
    }
}
