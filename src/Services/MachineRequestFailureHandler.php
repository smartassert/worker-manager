<?php

namespace App\Services;

use App\Entity\Machine;
use App\EventDispatcher\MachineStateChangedEventDispatcher;
use App\Exception\MachineActionFailedException;
use App\Message\MachineActionInterface;
use App\Repository\MachineRepository;
use App\Services\Entity\Factory\ActionFailureFactory;
use Psr\Log\LoggerInterface;
use SmartAssert\WorkerMessageFailedEventBundle\ExceptionHandlerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

readonly class MachineRequestFailureHandler implements ExceptionHandlerInterface
{
    public function __construct(
        private ActionFailureFactory $actionFailureFactory,
        private MessageHandlerExceptionStackFactory $exceptionStackFactory,
        private LoggerInterface $messengerAuditLogger,
        private MachineRepository $machineRepository,
        private MachineStateChangedEventDispatcher $machineStateChangedEventDispatcher,
        private MachineModelFactory $machineModelFactory,
    ) {}

    public function handle(Envelope $envelope, \Throwable $throwable): void
    {
        if ($throwable instanceof HandlerFailedException) {
            return;
        }

        $message = $envelope->getMessage();
        if (!$message instanceof MachineActionInterface) {
            return;
        }

        $machine = $this->machineRepository->find($message->getMachineId());
        if (!$machine instanceof Machine) {
            return;
        }

        if ($throwable instanceof UnrecoverableMessageHandlingException) {
            $throwable = $throwable->getPrevious() ?? $throwable;
        }

        foreach ($this->exceptionStackFactory->create($throwable) as $loggableException) {
            $this->messengerAuditLogger->critical(
                $loggableException->getMessage(),
                [
                    'message_id' => $message->getUniqueId(),
                    'machine_id' => $message->getMachineId(),
                    'code' => $loggableException->getCode(),
                    'exception' => $loggableException::class,
                ]
            );
        }

        if ($throwable instanceof MachineActionFailedException) {
            $throwable = $throwable->getExceptionStack()->first();
        }

        $machine->setState($message->getFailureState());
        $machineModel = $this->machineModelFactory->createFromEntity($machine);

        $actionFailure = $this->actionFailureFactory->create($machine, $message->getAction(), $throwable);
        $machineModel = $machineModel->withActionFailure($actionFailure);

        $this->machineStateChangedEventDispatcher->dispatchForKnownStateChange($machineModel);
    }
}
