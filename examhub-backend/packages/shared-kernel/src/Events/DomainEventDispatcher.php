<?php

declare(strict_types=1);

namespace ExamHub\SharedKernel\Events;

final class DomainEventDispatcher
{
    /** @var array<string, array<int, callable(DomainEvent): void>> */
    private array $listeners = [];

    /** @var array<int, DomainEvent> */
    private array $dispatched = [];

    public function subscribe(string $eventName, callable $listener): void
    {
        $this->listeners[$eventName][] = $listener;
    }

    public function dispatch(DomainEvent $event): void
    {
        $this->dispatched[] = $event;

        foreach ($this->listeners[$event->eventName()] ?? [] as $listener) {
            $listener($event);
        }
    }

    /**
     * @return array<int, DomainEvent>
     */
    public function dispatchedEvents(): array
    {
        return $this->dispatched;
    }
}
