<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Machine;
use App\Enum\MachineState;
use App\Enum\MessageHandlingReadiness;
use App\Event\MachineDeletedEvent;
use App\EventDispatcher\MachineStateChangedEventDispatcher;
use App\Exception\UnrecoverableExceptionInterface;
use App\Message\DeleteMachine;
use App\ReadinessAssessor\DeleteMachineReadinessAssessor;
use App\Repository\MachineRepository;
use App\Services\MachineManager\MachineManager;
use App\Services\MachineModelFactory;
use App\Services\UnhandleableMessageHandler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
class DeleteMachineHandler
{
    public function __construct(
        private DeleteMachineReadinessAssessor $readinessAssessor,
        private UnhandleableMessageHandler $unhandleableMessageHandler,
        private MachineManager $machineManager,
        private readonly MachineRepository $machineRepository,
        private EventDispatcherInterface $eventDispatcher,
        private MachineStateChangedEventDispatcher $machineStateChangedEventDispatcher,
        private MachineModelFactory $machineModelFactory,
    ) {}

    /**
     * @throws \Throwable
     */
    public function __invoke(DeleteMachine $message): void
    {
        $machineId = $message->getMachineId();

        $readiness = $this->readinessAssessor->isReady($machineId);
        if (MessageHandlingReadiness::NOW !== $readiness) {
            $this->unhandleableMessageHandler->handle($message, $readiness);

            return;
        }

        $machine = $this->machineRepository->find($machineId);
        if (!$machine instanceof Machine) {
            return;
        }

        $machine->setState(MachineState::DELETE_REQUESTED);
        $machineModel = $this->machineModelFactory->createFromEntity($machine);

        $this->machineStateChangedEventDispatcher->dispatchForKnownStateChange($machineModel);

        try {
            $this->machineManager->remove($machineId);
        } catch (UnrecoverableExceptionInterface $e) {
            throw new UnrecoverableMessageHandlingException($e->getMessage(), $e->getCode(), $e);
        }

        $this->eventDispatcher->dispatch(new MachineDeletedEvent($machine->getId()));
    }
}
