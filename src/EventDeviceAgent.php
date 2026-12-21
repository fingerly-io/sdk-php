<?php

declare(strict_types=1);

namespace Fingerly;

/** The browser or app that sent a report: `EventDevice::$agent`. */
final class EventDeviceAgent
{
    /**
     * @param string      $name    the browser or app by name, such as `Chrome` ({@see Browser}) or `iOS App`; the API
     *                             can add names
     * @param null|string $version the browser's major version. Null on an app
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $version,
    ) {}
}
