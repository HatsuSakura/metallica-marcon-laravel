<?php

namespace App\Notifications;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderDraft;
use App\Models\OrderSubmission;
use App\Services\OrderIntake\IntakePayload;
use Illuminate\Notifications\Notification;

class OrderIntakeUpdated extends Notification
{
    public const TYPE = 'order-intake-update';

    public function __construct(public string $event, public int $intakeId) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return self::TYPE;
    }

    public function toDatabase(object $notifiable): array
    {
        $draft = $this->event === 'draft_created';
        $record = $draft ? OrderDraft::findOrFail($this->intakeId) : OrderSubmission::findOrFail($this->intakeId);
        $customer = Customer::find($draft ? ($record->payload['customer_id'] ?? null) : Order::find($record->order_id)?->customer_id)?->company_name;
        $missing = $draft ? count(app(IntakePayload::class)->missing($record->payload)) : null;

        return ['customer' => $customer, 'missing_count' => $missing, 'event' => $this->event, 'intake_id' => $this->intakeId, 'message' => ($draft ? 'Nuova bozza' : 'Integrazione proposta · Ordine #'.$record->order_id).' — '.($customer ?? 'Cliente da identificare'), 'url' => route($draft ? 'order-intake.drafts.show' : 'order-intake.submissions.show', $this->intakeId)];
    }
}
