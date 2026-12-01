<?php

namespace App\Services;

use App\Enum\MachineProvider;
use App\Enum\MachineState;
use App\Enum\MachineStateCategory;
use App\Event\CreateMachineEvent;
use App\Event\MachineCreatedEvent;
use App\Event\MachineDeletedEvent;
use App\Event\MachineEventInterface;
use App\Event\MachineRetrievedEvent;
use App\Event\MachineStateChangedEvent;
use App\Event\MachineTerminatedEvent;
use App\Model\Machine;
use App\Repository\MachineRepository;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

readonly class MachineMutator implements EventSubscriberInterface
{
    public function __construct(
        private MachineRepository $machineRepository,
    ) {}

    /**
     * @return array<class-string, array<mixed>>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            MachineCreatedEvent::class => [
                ['updateFromRemoteMachineEvent', 1000],
            ],
            MachineRetrievedEvent::class => [
                ['updateFromRemoteMachineEvent', 1000],
            ],
            CreateMachineEvent::class => [
                ['setStateForCreateMachineEvent', 1000],
            ],
            MachineDeletedEvent::class => [
                ['setStateForMachineDeletedEvent', 1000],
            ],
            MachineTerminatedEvent::class => [
                ['setStateForMachineTerminatedEvent', 1000],
            ],
            MachineStateChangedEvent::class => [
                ['setStateForMachineStateChangedEvent', 2000],
            ],
        ];
    }

    public function updateFromRemoteMachine(Machine $machine): void
    {
        $entity = $this->machineRepository->find($machine->getId());
        if (null === $entity) {
            return;
        }

        $entity->setIpAddresses($machine->getIpAddresses());

        $provider = $machine->getProvider();
        if ($provider instanceof MachineProvider) {
            $entity->setProvider($provider);
        }

        $this->machineRepository->add($entity);
    }

    public function updateFromRemoteMachineEvent(MachineCreatedEvent|MachineRetrievedEvent $event): void
    {
        $this->updateFromRemoteMachine($event->machine);
    }

    public function setStateForCreateMachineEvent(CreateMachineEvent $event): void
    {
        $this->setState($event, MachineState::CREATE_RECEIVED);
    }

    public function setStateForMachineDeletedEvent(MachineDeletedEvent $event): void
    {
        $this->setState($event, MachineState::DELETE_REQUESTED);
    }

    public function setStateForMachineTerminatedEvent(MachineTerminatedEvent $event): void
    {
        $this->setState($event, MachineState::DELETE_DELETED);
    }

    public function setStateForMachineStateChangedEvent(MachineStateChangedEvent $event): void
    {
        $this->setState($event, $event->machine->getState());
    }

    private function setState(MachineEventInterface $event, MachineState $newState): void
    {
        $machine = $this->machineRepository->find($event->getMachineId());
        if (null === $machine) {
            return;
        }

        $currentStateCategory = MachineStateCategory::fromState($machine->getState());
        $nextStateCategory = MachineStateCategory::fromState($newState);

        if (
            !$machine->getState()->isResettable()
            && !$currentStateCategory->hasNext($nextStateCategory)
        ) {
            return;
        }

        $machine->setState($newState);
        $this->machineRepository->add($machine);
    }
}
