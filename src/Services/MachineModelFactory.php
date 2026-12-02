<?php

namespace App\Services;

use App\Entity\ActionFailure;
use App\Entity\Machine as MachineEntity;
use App\Model\Machine as MachineModel;
use App\Model\RemoteMachineInterface;

class MachineModelFactory
{
    public function createFromEntity(MachineEntity $entity, ?ActionFailure $actionFailure = null): MachineModel
    {
        $machineModel = new MachineModel(
            $entity->getId(),
            $entity->getState(),
            $entity->getIpAddresses(),
            $entity->getProvider(),
        );

        if ($actionFailure instanceof ActionFailure) {
            $machineModel = $machineModel->withActionFailure($actionFailure);
        }

        return $machineModel;
    }

    /**
     * @param non-empty-string $machineId
     */
    public function createFromRemoteMachine(
        string $machineId,
        RemoteMachineInterface $remoteMachine,
    ): MachineModel {
        return new MachineModel(
            $machineId,
            $remoteMachine->getState(),
            $remoteMachine->getIpAddresses(),
            $remoteMachine->getProvider(),
        );
    }
}
