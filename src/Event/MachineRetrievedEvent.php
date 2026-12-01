<?php

declare(strict_types=1);

namespace App\Event;

use App\Model\Machine;
use Symfony\Contracts\EventDispatcher\Event;

class MachineRetrievedEvent extends Event implements MachineEventInterface
{
    public function __construct(
        public readonly Machine $machine,
    ) {}

    public function getMachineId(): string
    {
        return $this->machine->getId();
    }
}
