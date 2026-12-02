<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\ActionFailure;
use App\Entity\Machine;
use App\Enum\MessageHandlingReadiness;
use App\Event\MachineRetrievedEvent;
use App\EventDispatcher\MachineStateChangedEventDispatcher;
use App\Exception\UnrecoverableExceptionInterface;
use App\Message\GetMachine;
use App\ReadinessAssessor\ReadinessAssessorInterface;
use App\Repository\ActionFailureRepository;
use App\Repository\MachineRepository;
use App\Services\MachineManager\MachineManager;
use App\Services\MachineModelFactory;
use App\Services\UnhandleableMessageHandler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
final readonly class GetMachineHandler
{
    public function __construct(
        private ReadinessAssessorInterface $readinessAssessor,
        private UnhandleableMessageHandler $unhandleableMessageHandler,
        private MachineManager $machineManager,
        private MachineRepository $machineRepository,
        private EventDispatcherInterface $eventDispatcher,
        private MachineStateChangedEventDispatcher $machineStateChangedEventDispatcher,
        private MachineModelFactory $machineModelFactory,
        private ActionFailureRepository $actionFailureRepository,
    ) {}

    /**
     * @throws \Throwable
     */
    public function __invoke(GetMachine $message): void
    {
        $readiness = $this->readinessAssessor->isReady($message->getMachineId());
        if (MessageHandlingReadiness::NOW !== $readiness) {
            $this->unhandleableMessageHandler->handle($message, $readiness);

            return;
        }

        $machine = $this->machineRepository->find($message->getMachineId());
        if (!$machine instanceof Machine) {
            return;
        }

        try {
            $remoteMachine = $this->machineManager->get($machine);
        } catch (UnrecoverableExceptionInterface $e) {
            throw new UnrecoverableMessageHandlingException($e->getMessage(), $e->getCode(), $e);
        }

        $currentMachineModel = $this->machineModelFactory->createFromEntity($machine);
        $newMachineModel = $this->machineModelFactory->createFromRemoteMachine(
            $message->getMachineId(),
            $remoteMachine,
        );

        $actionFailure = $this->actionFailureRepository->find($message->getMachineId());
        if ($actionFailure instanceof ActionFailure) {
            $newMachineModel = $newMachineModel->withActionFailure($actionFailure);
        }

        $this->machineStateChangedEventDispatcher->dispatch($currentMachineModel, $newMachineModel);
        $this->eventDispatcher->dispatch(new MachineRetrievedEvent($newMachineModel));
    }
}
