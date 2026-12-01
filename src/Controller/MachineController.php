<?php

namespace App\Controller;

use App\Entity\Machine;
use App\Enum\MachineState;
use App\EventDispatcher\MachineStateChangedEventDispatcher;
use App\MessageDispatcher\DeleteMachineDispatcherInterface;
use App\MessageDispatcher\FindMachineForCreationDispatcherInterface;
use App\MessageDispatcher\FindMachineForRetrievalDispatcherInterface;
use App\Repository\ActionFailureRepository;
use App\Repository\MachineRepository;
use App\Request\MachineRequest;
use App\Response\BadMachineCreateRequestResponse;
use App\Services\MachineModelFactory;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/machine/{id}')]
readonly class MachineController
{
    public function __construct(
        private MachineRepository $machineRepository,
        private MachineStateChangedEventDispatcher $machineStateChangedEventDispatcher,
        private MachineModelFactory $machineModelFactory,
    ) {}

    /**
     * @throws ExceptionInterface
     */
    #[Route(methods: ['POST'])]
    public function create(
        MachineRequest $request,
        FindMachineForCreationDispatcherInterface $messageDispatcher,
    ): JsonResponse {
        $machine = $this->machineRepository->find($request->id);
        if ($machine instanceof Machine) {
            if (!$machine->getState()->isResettable()) {
                return BadMachineCreateRequestResponse::createIdTakenResponse();
            }
        } else {
            $machine = new Machine($request->id, $request->notifyUrl);
            $machine->setState(MachineState::CREATE_RECEIVED);
            $this->machineRepository->add($machine);
        }

        $machineModel = $this->machineModelFactory->createFromEntity($machine);

        $this->machineStateChangedEventDispatcher->dispatchForKnownStateChange($machineModel);
        $messageDispatcher->dispatchForMachine($machine);

        return new JsonResponse($machineModel, 202);
    }

    /**
     * @throws ExceptionInterface
     */
    #[Route(methods: ['GET', 'HEAD'])]
    public function status(
        MachineRequest $request,
        FindMachineForRetrievalDispatcherInterface $messageDispatcher,
        ActionFailureRepository $actionFailureRepository,
    ): JsonResponse {
        $machine = $this->machineRepository->find($request->id);

        if (!$machine instanceof Machine) {
            $machine = new Machine($request->id, $request->notifyUrl);
            $machine->setState(MachineState::FIND_RECEIVED);
            $this->machineRepository->add($machine);

            $machineModel = $this->machineModelFactory->createFromEntity(
                $machine,
                $actionFailureRepository->find($request->id),
            );

            $this->machineStateChangedEventDispatcher->dispatchForKnownStateChange($machineModel);
            $messageDispatcher->dispatchForMachine($machine);
        }

        $machineModel = $this->machineModelFactory->createFromEntity(
            $machine,
            $actionFailureRepository->find($request->id),
        );

        return new JsonResponse($machineModel);
    }

    /**
     * @throws ExceptionInterface
     */
    #[Route(methods: ['DELETE'])]
    public function delete(
        MachineRequest $request,
        DeleteMachineDispatcherInterface $messageDispatcher,
    ): JsonResponse {
        $machine = $this->machineRepository->find($request->id);

        if (!$machine instanceof Machine) {
            $machine = new Machine($request->id, $request->notifyUrl);
            $machine->setState(MachineState::DELETE_RECEIVED);
            $this->machineRepository->add($machine);
        }

        $machineModel = $this->machineModelFactory->createFromEntity($machine);

        $this->machineStateChangedEventDispatcher->dispatchForKnownStateChange($machineModel);
        $messageDispatcher->dispatchForMachine($machine);

        return new JsonResponse($machineModel, 202);
    }
}
