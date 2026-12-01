<?php

declare(strict_types=1);

namespace App\Event;

use App\Model\Machine;

class MachineStateChangedEvent extends AbstractMachineEvent implements MachineEventInterface
{
    public function __construct(
        public readonly Machine $machine,
    ) {
        parent::__construct($machine->getId());
    }
}
