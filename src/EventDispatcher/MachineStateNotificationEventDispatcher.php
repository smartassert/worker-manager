<?php

declare(strict_types=1);

namespace App\EventDispatcher;

use App\Event\MachineStateChangedEvent;
use App\Event\MachineStateNotificationEvent;
use App\Repository\ActionFailureRepository;
use App\Repository\MachineRepository;
use App\Services\MachineModelFactory;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final readonly class MachineStateNotificationEventDispatcher implements EventSubscriberInterface
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private MachineRepository $machineRepository,
        private ActionFailureRepository $actionFailureRepository,
        private MachineModelFactory $machineModelFactory,
    ) {}

    /**
     * @return array<class-string, array<mixed>>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            MachineStateChangedEvent::class => [
                ['dispatch', 500],
            ],
        ];
    }

    public function dispatch(MachineStateChangedEvent $event): void
    {
        $machine = $this->machineRepository->find($event->getMachineId());
        if (null === $machine) {
            return;
        }

        $notifyUrl = $machine->getNotifyUrl();
        if (null === $notifyUrl) {
            return;
        }

        $machineModel = $this->machineModelFactory->createFromEntity(
            $machine,
            $this->actionFailureRepository->find($event->getMachineId()),
        );

        $notificationEvent = new MachineStateNotificationEvent($machine->getId(), $machineModel, $notifyUrl);

        $this->eventDispatcher->dispatch($notificationEvent);
    }
}
