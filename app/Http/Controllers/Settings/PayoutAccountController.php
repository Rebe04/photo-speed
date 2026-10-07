<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Payouts\UpdatePayoutAccount;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PayoutAccountUpdateRequest;
use App\Models\PayoutAccount;
use App\Models\User;
use App\Support\Banks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PayoutAccountController extends Controller
{
    public function edit(Request $request): Response
    {
        Gate::authorize('edit', PayoutAccount::class);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/payout-account', [
            'account' => $user->payoutAccount?->summary(),
            'holder' => $user->hasIdentityDocument() ? [
                'name' => $user->name,
                'document' => $user->document_type->label().' '.$user->document_number,
            ] : null,
            // Dónde completar el documento si falta.
            'identityUrl' => $user->hasRole(Role::Photographer)
                ? route('photographer-profile.edit')
                : route('organizer-profile.edit'),
            'banks' => Banks::options(),
        ]);
    }

    public function update(PayoutAccountUpdateRequest $request, UpdatePayoutAccount $updateAccount): RedirectResponse
    {
        $updateAccount->handle($request->user(), $request->payoutMethod(), $request->destination());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payout account saved.')]);

        return to_route('payout-account.edit');
    }
}
