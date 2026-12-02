<?php

declare(strict_types=1);

namespace App\Model;

use App\Entity\ActionFailure;
use App\Enum\MachineProvider;
use App\Enum\MachineState;
use App\Enum\MachineStateCategory;

readonly class Machine implements SerializableMachineInterface
{
    /**
     * @param non-empty-string $id
     * @param string[]         $ipAddresses
     */
    public function __construct(
        private string $id,
        private MachineState $state,
        private array $ipAddresses,
        private ?MachineProvider $provider,
        private ?ActionFailure $actionFailure = null,
    ) {}

    /**
     * @return non-empty-string
     */
    public function getId(): string
    {
        return $this->id;
    }

    public function getState(): MachineState
    {
        return $this->state;
    }

    /**
     * @return string[]
     */
    public function getIpAddresses(): array
    {
        return $this->ipAddresses;
    }

    public function getProvider(): ?MachineProvider
    {
        return $this->provider;
    }

    public function withActionFailure(ActionFailure $actionFailure): self
    {
        return new Machine(
            $this->getId(),
            $this->getState(),
            $this->getIpAddresses(),
            $this->getProvider(),
            $actionFailure,
        );
    }

    public function jsonSerialize(): array
    {
        $stateCategory = MachineStateCategory::fromState($this->state);
        $hasEndState = MachineStateCategory::END === $stateCategory;

        $previousStates = [];
        foreach ($this->state->getPreviousStates() as $previousState) {
            $previousStates[] = $previousState->value;
        }

        return [
            'id' => $this->id,
            'state' => $this->state->value,
            'ip_addresses' => $this->ipAddresses,
            'state_category' => $stateCategory->value,
            'action_failure' => $this->actionFailure?->toArray(),
            'has_active_state' => MachineStateCategory::ACTIVE === $stateCategory,
            'has_ending_state' => MachineStateCategory::ENDING === $stateCategory,
            'meta_state' => [
                'pending' => $this->state->isPending(),
                'ended' => $hasEndState,
                'succeeded' => $hasEndState && false === $this->state->isFailed(),
            ],
            'previous_states' => $previousStates,
        ];
    }

    public function toArray(): array
    {
        return $this->jsonSerialize();
    }
}
