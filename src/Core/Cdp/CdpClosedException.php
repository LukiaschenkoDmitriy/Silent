<?php declare(strict_types=1);

namespace Silent\Core\Cdp;

/** The CDP WebSocket was closed: the session or the browser went away */
final class CdpClosedException extends CdpException {}
