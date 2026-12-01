<?php

declare(strict_types=1);

namespace App\EventDispatcher;

use App\Event\MachineStateChangedEvent;
use App\Model\Machine;
use Psr\EventDispatcher\EventDispatcherInterface;

final readonly class MachineStateChangedEventDispatcher
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher
    ) {}

    public function dispatchForKnownStateChange(Machine $new): void
    {
        $this->eventDispatcher->dispatch(new MachineStateChangedEvent($new));
    }

    public function dispatch(Machine $current, Machine $new): void
    {
        if ($current->getState() !== $new->getState() || $current->getIpAddresses() !== $new->getIpAddresses()) {
            $this->eventDispatcher->dispatch(new MachineStateChangedEvent($new));
        }
    }
}
