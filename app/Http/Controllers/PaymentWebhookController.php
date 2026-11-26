<?php

namespace App\Http\Controllers;

use App\Filament\Client\Resources\ClientProjectResource as BuyerClientProjectResource;
use App\Models\ClientPaymentTransaction;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\ClientPaymentService;
use App\Services\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Handles server-to-server payment gateway webhooks and buyer browser return redirects.
 * Browser return URLs NEVER mutate payment status to paid.
 */
class PaymentWebhookController extends Controller
{
    public function __construct(private ClientPaymentService $payments) {}

    public function handle(Request $request, PaymentGateway $gateway): JsonResponse
    {
        $result = $this->payments->handleWebhook($gateway, $request);

        return response()->json([
            'status' => $result['processing_status'],
            'message' => $result['message'],
        ], $result['http_status']);
    }

    /**
     * Read-only return landing page after a buyer finishes or leaves a payment gateway checkout.
     * Strictly displays database status verified by server-to-server webhook; ignores URL query params.
     */
    public function return(Request $request, string $transaction): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return redirect()->guest(route('filament.client.auth.login'));
        }

        $tx = ClientPaymentTransaction::query()
            ->with(['term.status', 'term.project', 'gateway'])
            ->find($transaction);

        if (! $tx || ! $tx->term || ! $tx->term->project) {
            abort(404);
        }

        $term = $tx->term;
        $isBuyer = Gate::forUser($user)->allows('accessAsBuyer', $term);
        $isInternal = Gate::forUser($user)->allows('view', $term);

        if (! $isBuyer && ! $isInternal) {
            abort(404);
        }

        $projectUrl = $isBuyer
            ? BuyerClientProjectResource::getUrl('view', ['record' => $term->project], panel: 'client').'?tab=payments'
            : route('filament.admin.resources.client-projects.view', ['record' => $term->project]).'?tab=payments';

        $receiptUrl = $term->isPaid() && filled($term->receipt_number)
            ? route($isBuyer ? 'client.payments.receipt' : 'admin.client-payments.receipt', ['term' => $term->id])
            : null;

        $settings = app(SiteSettings::class);
        $zone = (string) $settings->get('timezone', 'Asia/Jakarta');
        $dateTimeFormat = (string) $settings->get('date_format', 'd M Y').' '.(string) $settings->get('time_format', 'H:i');

        return response()
            ->view('payments.return', [
                'transaction' => $tx,
                'term' => $term,
                'project' => $term->project,
                'gateway' => $tx->gateway,
                'projectUrl' => $projectUrl,
                'receiptUrl' => $receiptUrl,
                'zone' => $zone,
                'dateTimeFormat' => $dateTimeFormat,
                'siteName' => (string) $settings->get('site_name', 'Gavreka'),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
