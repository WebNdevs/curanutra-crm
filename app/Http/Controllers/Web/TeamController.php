<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AgentProfile;
use App\Models\Lead;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function index(): View
    {
        $profiles = AgentProfile::query()->with('user')->orderBy('routing_group')->orderBy('user_id')->get();
        $openCounts = $profiles->isNotEmpty()
            ? Lead::query()
                ->whereIn('owner_user_id', $profiles->pluck('user_id'))
                ->whereNotIn('status', ['converted', 'lost', 'archived'])
                ->selectRaw('owner_user_id, COUNT(*) as cnt')
                ->groupBy('owner_user_id')
                ->pluck('cnt', 'owner_user_id')
            : collect();

        foreach ($profiles as $profile) {
            $profile->open_lead_count = (int) ($openCounts[$profile->user_id] ?? 0);
        }

        $users = User::query()->orderBy('name')->get();
        $cursors = DB::table('cn_rr_cursors')->orderBy('routing_group')->get();

        return view('crm.team.index', compact('profiles', 'users', 'cursors'));
    }

    public function storeProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'team_id' => 'required|integer|min:1',
            'routing_group' => 'required|string|max:100',
            'max_open_leads' => 'required|integer|min:1|max:5000',
            'work_start' => 'nullable|required_with:work_end|date_format:H:i',
            'work_end' => 'nullable|required_with:work_start|date_format:H:i',
            'active' => 'nullable|boolean',
            'accepts_new_leads' => 'nullable|boolean',
        ]);

        $hours = (!empty($data['work_start']) && !empty($data['work_end']))
            ? json_encode(['start' => $data['work_start'], 'end' => $data['work_end']])
            : null;

        $targetUser = User::query()->findOrFail((int) $data['user_id']);
        if ($targetUser->hasRole('analyst')) {
            return back()->withInput()->with('error', 'Analyst accounts are read-only and cannot be added to lead routing.');
        }

        if (!$request->user()->hasRole('admin')) {
            if ((int) $data['team_id'] !== (int) $request->user()->team_id || (int) $targetUser->team_id !== (int) $request->user()->team_id || $targetUser->hasRole('admin')) {
                abort(403, 'Only Admin can manage profiles across teams or for admin accounts.');
            }
        }

        $profile = AgentProfile::query()->updateOrCreate(
            [
                'user_id' => (int) $data['user_id'],
                'routing_group' => strtolower(trim($data['routing_group'])),
            ],
            [
                'team_id' => (int) $data['team_id'],
                'active' => $request->boolean('active'),
                'accepts_new_leads' => $request->boolean('accepts_new_leads'),
                'max_open_leads' => (int) $data['max_open_leads'],
                'working_hours_json' => $hours,
            ]
        );

        if ($request->user()->hasRole('admin')) {
            User::query()->whereKey((int) $data['user_id'])->update(['team_id' => (int) $data['team_id']]);
            AgentProfile::query()->where('user_id', (int) $data['user_id'])->update(['team_id' => (int) $data['team_id']]);
        }
        AuditService::log('user', $request->user()->id, 'team.profile_saved', 'agent_profile', $profile->id, [
            'user_id' => (int) $data['user_id'],
            'team_id' => (int) $data['team_id'],
        ]);

        return back()->with('success', 'Routing agent saved.');
    }

    public function destroyProfile(Request $request, int $id): RedirectResponse
    {
        $profile = AgentProfile::query()->findOrFail($id);
        if (!$request->user()->hasRole('admin') && (int) $profile->team_id !== (int) $request->user()->team_id) {
            abort(403);
        }

        $profile->delete();
        AuditService::log('user', $request->user()->id, 'team.profile_deleted', 'agent_profile', $id);
        return back()->with('success', 'Agent profile removed.');
    }

    public function storeUser(Request $request): RedirectResponse
    {
        if (!$request->user()->hasRole('admin')) {
            abort(403);
        }

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190|unique:users,email',
            'role' => 'required|in:admin,supervisor,agent,analyst',
            'team_id' => 'required|integer|min:1',
            'password' => ['required', Password::min(12)],
        ]);

        $newUser = User::query()->create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'role' => $data['role'],
            'team_id' => (int) $data['team_id'],
            'is_active' => true,
            'password' => Hash::make($data['password']),
        ]);

        AuditService::log('user', $request->user()->id, 'team.user_created', 'user', $newUser->id, [
            'role' => $data['role'],
            'team_id' => $data['team_id'],
        ]);

        return back()->with('success', "Staff account created for {$newUser->name}.");
    }
}
