<?php

namespace App\Http\Controllers;

use App\Enums\RescueRole;
use App\Models\User;
use Illuminate\View\View;

class PersonController extends Controller
{
    public function ranking(): View
    {
        return view('people.ranking', [
            'rankings' => collect(RescueRole::cases())
                ->mapWithKeys(fn (RescueRole $role) => [$role->value => User::ranking($role)->limit(50)->get()]),
        ]);
    }

    public function show(User $user): View
    {
        return view('people.show', [
            'person' => $user,
            'rescues' => $user->rescues()->with('participants')->latest('happened_on')->get()->unique('id'),
        ]);
    }
}
