<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Machine;
use App\Enum\MachineState;
use App\Enum\MessageHandlingReadiness;
use App\Event\MachineCreatedEvent;
use App\EventDispatcher\MachineStateChangedEventDispatcher;
use App\Exception\UnrecoverableExceptionInterface;
use App\Message\CreateMachine;
use App\ReadinessAssessor\CreateMachineReadinessAssessor;
use App\Repository\MachineRepository;
use App\Services\MachineManager\MachineManager;
use App\Services\MachineModelFactory;
use App\Services\UnhandleableMessageHandler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
readonly class CreateMachineHandler
{
    public function __construct(
        private CreateMachineReadinessAssessor $readinessAssessor,
        private UnhandleableMessageHandler $unhandleableMessageHandler,
        private MachineManager $machineManager,
        private MachineRepository $machineRepository,
        private EventDispatcherInterface $eventDispatcher,
        private MachineStateChangedEventDispatcher $machineStateChangedEventDispatcher,
        private MachineModelFactory $machineModelFactory,
    ) {}

    /**
     * @throws \Throwable
     */
    public function __invoke(CreateMachine $message): void
    {
        $readiness = $this->readinessAssessor->isReady($message->getMachineId());
        if (MessageHandlingReadiness::NOW !== $readiness) {
            $this->unhandleableMessageHandler->handle($message, $readiness);

            return;
        }

        $machineEntity = $this->machineRepository->find($message->getMachineId());
        if (!$machineEntity instanceof Machine) {
            return;
        }

        $machineEntity->setState(MachineState::CREATE_REQUESTED);

        $currentMachineModel = $this->machineModelFactory->createFromEntity($machineEntity);

        $this->machineStateChangedEventDispatcher->dispatchForKnownStateChange($currentMachineModel);

        try {
            $remoteMachine = $this->machineManager->create($machineEntity);
        } catch (UnrecoverableExceptionInterface $e) {
            throw new UnrecoverableMessageHandlingException($e->getMessage(), $e->getCode(), $e);
        }

        $newMachineModel = $this->machineModelFactory->createFromRemoteMachine(
            $message->getMachineId(),
            $remoteMachine,
        );

        $this->machineStateChangedEventDispatcher->dispatch($currentMachineModel, $newMachineModel);
        $this->eventDispatcher->dispatch(new MachineCreatedEvent($newMachineModel));
    }
}
