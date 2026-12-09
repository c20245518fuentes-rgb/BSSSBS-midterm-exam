<?php

namespace App\Http\Controllers;

use App\Models\BillingInvoice;
use App\Notifications\AppointmentNotification;
use App\Services\BillingInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BillingInvoiceController extends Controller
{
    public function pay(
        Request $request,
        BillingInvoice $invoice,
        BillingInvoiceService $billingInvoiceService,
    ): RedirectResponse {
        abort_unless($request->user()->canManageStudio(), 403);

        $paidInvoice = $billingInvoiceService->markAsPaid($invoice->id);
        $paidInvoice->appointment->load('client.user');
        $paidInvoice->appointment->client?->user?->notify(
            new AppointmentNotification($paidInvoice->appointment, 'paid'),
        );

        return to_route('appointments.index')->with('success', 'Invoice paid; appointment marked completed.');
    }
}
