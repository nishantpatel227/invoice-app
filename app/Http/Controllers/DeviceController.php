<?php

namespace App\Http\Controllers;

use App\Models\UserDevice;
use App\Support\Devices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Sign out one device, or every device but this one. */
class DeviceController extends Controller
{
    public function destroy(Request $request, UserDevice $device)
    {
        abort_unless($device->user_id === $request->user()->id, 404);
        abort_if($device->device_id === Devices::id($request), 422, 'Use Sign out to leave this device.');

        // TrackDevice signs it out on its next visit, even if it was set to stay signed in
        $device->forceFill(['signed_out_at' => now()])->save();
        $this->toast('That device is signed out.');

        return back();
    }

    public function destroyOthers(Request $request)
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $user = $request->user();

        // Invalidates "keep me signed in" everywhere else, then ends their sessions
        Auth::logoutOtherDevices($request->input('password'));
        $user->devices()->where('device_id', '!=', Devices::id($request))->whereNull('signed_out_at')->update(['signed_out_at' => now()]);
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        }

        $this->toast('Signed out of all your other devices.');

        return back();
    }
}
