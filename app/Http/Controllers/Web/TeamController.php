<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AgentProfile;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\User;
use App\Services\AuditService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $isAdmin = $user->hasRole('admin');
        $userTeamId = (int) $user->team_id;

        $profilesQuery = AgentProfile::query()
            ->with('user')
            ->orderBy('routing_group')
            ->orderBy('user_id');

        if (!$isAdmin) {
            $profilesQuery->where('team_id', $userTeamId);
        }

        $profiles = $profilesQuery->get();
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

        $eligibleUsersQuery = User::query()
            ->where('is_active', true)
            ->where('role', '!=', 'analyst')
            ->orderBy('name');

        if (!$isAdmin) {
            $eligibleUsersQuery->where('team_id', $userTeamId)->where('role', '!=', 'admin');
        }
        $users = $eligibleUsersQuery->get();

        $cursorsQuery = DB::table('cn_rr_cursors')->orderBy('routing_group');
        if (!$isAdmin) {
            if ($userTeamId === 1) {
                $cursorsQuery->where('routing_group', 'not like', '%:t%');
            } else {
                $cursorsQuery->where('routing_group', 'like', '%:t' . $userTeamId);
            }
        }
        $cursors = $cursorsQuery->get();

        $editingProfile = null;
        if ($request->filled('edit_profile')) {
            $editingProfile = AgentProfile::query()->with('user')->find((int) $request->input('edit_profile'));
            if ($editingProfile && !$isAdmin && ((int) $editingProfile->team_id !== $userTeamId || $editingProfile->user?->hasRole('admin'))) {
                abort(403, 'You cannot edit routing profiles outside your team.');
            }
        }

        $staffUsers = null;
        $staffOpenCounts = collect();
        $staffProfilesByUser = collect();
        $staffLastLogins = collect();
        $staffLastActives = collect();
        $teamSummary = collect();
        $editingUser = null;

        if ($isAdmin) {
            $staffQuery = User::query();

            if ($request->filled('q')) {
                $search = '%' . str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->input('q'))) . '%';
                $staffQuery->where(function ($q) use ($search): void {
                    $q->where('name', 'like', $search)->orWhere('email', 'like', $search);
                });
            }
            if ($request->filled('team_id')) {
                $staffQuery->where('team_id', max(1, (int) $request->input('team_id')));
            }
            if ($request->filled('role') && in_array((string) $request->input('role'), ['admin', 'supervisor', 'agent', 'analyst'], true)) {
                $staffQuery->where('role', (string) $request->input('role'));
            }
            if ($request->input('status') === 'active') {
                $staffQuery->where('is_active', true);
            } elseif ($request->input('status') === 'inactive') {
                $staffQuery->where('is_active', false);
            }

            $staffUsers = $staffQuery
                ->orderBy('team_id')
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString();

            $listedIds = $staffUsers->getCollection()->pluck('id');
            if ($listedIds->isNotEmpty()) {
                $staffOpenCounts = Lead::query()
                    ->whereIn('owner_user_id', $listedIds)
                    ->whereNotIn('status', ['converted', 'lost', 'archived'])
                    ->selectRaw('owner_user_id, COUNT(*) as cnt')
                    ->groupBy('owner_user_id')
                    ->pluck('cnt', 'owner_user_id');

                $staffProfilesByUser = AgentProfile::query()
                    ->whereIn('user_id', $listedIds)
                    ->orderBy('routing_group')
                    ->get()
                    ->groupBy('user_id');

                $auditLoginMap = AuditLog::query()
                    ->where('actor_type', 'user')
                    ->where('action', 'auth.login')
                    ->whereIn('actor_id', $listedIds)
                    ->selectRaw('actor_id, MAX(created_at) as last_at')
                    ->groupBy('actor_id')
                    ->pluck('last_at', 'actor_id');

                $sessionActivityMap = (config('session.driver') === 'database' && Schema::hasTable('sessions'))
                    ? DB::table('sessions')
                        ->whereIn('user_id', $listedIds)
                        ->selectRaw('user_id, MAX(last_activity) as last_ts')
                        ->groupBy('user_id')
                        ->pluck('last_ts', 'user_id')
                    : collect();

                foreach ($staffUsers->getCollection() as $member) {
                    $loginAt = $member->last_login_at;
                    if (!$loginAt && !empty($auditLoginMap[$member->id])) {
                        $loginAt = Carbon::parse($auditLoginMap[$member->id], 'UTC');
                    }

                    $activeAt = $member->last_active_at;
                    if (!$activeAt && !empty($sessionActivityMap[$member->id])) {
                        $activeAt = Carbon::createFromTimestamp((int) $sessionActivityMap[$member->id], 'UTC');
                    }
                    if (!$activeAt) {
                        $activeAt = $loginAt;
                    }

                    $staffLastLogins->put($member->id, $loginAt);
                    $staffLastActives->put($member->id, $activeAt);
                }
            }

            $teamLeadCounts = Lead::query()
                ->whereNotIn('status', ['converted', 'lost', 'archived'])
                ->selectRaw('team_id, COUNT(*) as cnt')
                ->groupBy('team_id')
                ->pluck('cnt', 'team_id');

            $teamSummary = User::query()
                ->selectRaw('team_id, COUNT(*) as total_users, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_users')
                ->groupBy('team_id')
                ->orderBy('team_id')
                ->get()
                ->map(function ($row) use ($teamLeadCounts) {
                    return (object) [
                        'team_id' => (int) $row->team_id,
                        'total_users' => (int) $row->total_users,
                        'active_users' => (int) $row->active_users,
                        'open_leads' => (int) ($teamLeadCounts[$row->team_id] ?? 0),
                    ];
                });

            if ($request->filled('edit_user')) {
                $editingUser = User::query()->find((int) $request->input('edit_user'));
            }
        }

        return view('crm.team.index', compact(
            'profiles',
            'users',
            'cursors',
            'isAdmin',
            'editingProfile',
            'staffUsers',
            'staffOpenCounts',
            'staffProfilesByUser',
            'staffLastLogins',
            'staffLastActives',
            'teamSummary',
            'editingUser'
        ));
    }

    public function storeProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'team_id' => 'required|integer|min:1|max:9999',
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

        if (!$targetUser->is_active && $request->boolean('active')) {
            return back()->withInput()->with('error', 'Inactive staff accounts cannot be activated in Round Robin routing.');
        }

        if (!$request->user()->hasRole('admin')) {
            if ((int) $data['team_id'] !== (int) $request->user()->team_id || (int) $targetUser->team_id !== (int) $request->user()->team_id || $targetUser->hasRole('admin')) {
                abort(403, 'Only Super Admin can manage profiles across teams or for admin accounts.');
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

        return redirect()->route('crm.team.index')->with('success', 'Routing agent saved.');
    }

    public function destroyProfile(Request $request, int $id): RedirectResponse
    {
        $profile = AgentProfile::query()->with('user')->findOrFail($id);
        if (!$request->user()->hasRole('admin') && ((int) $profile->team_id !== (int) $request->user()->team_id || $profile->user?->hasRole('admin'))) {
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
            'team_id' => 'required|integer|min:1|max:9999',
            'password' => ['required', Password::min(12)],
        ]);

        $newUser = User::query()->create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'role' => $data['role'],
            'team_id' => (int) $data['team_id'],
            'is_active' => true,
            'password' => Hash::make($data['password']),
        ]);

        AuditService::log('user', $request->user()->id, 'team.user_created', 'user', $newUser->id, [
            'role' => $data['role'],
            'team_id' => (int) $data['team_id'],
        ]);

        return back()->with('success', "Staff account created for {$newUser->name}.");
    }

    public function updateUser(Request $request, int $id): RedirectResponse
    {
        if (!$request->user()->hasRole('admin')) {
            abort(403);
        }

        $target = User::query()->findOrFail($id);

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($target->id)],
            'role' => 'required|in:admin,supervisor,agent,analyst',
            'team_id' => 'required|integer|min:1|max:9999',
            'is_active' => 'nullable|boolean',
            'password' => ['nullable', Password::min(12)],
        ]);

        $newActive = $request->boolean('is_active');
        $newRole = $data['role'];
        $newTeamId = (int) $data['team_id'];

        if ($target->id === $request->user()->id) {
            if ($newRole !== 'admin') {
                return back()->withInput()->with('error', 'You cannot remove Super Admin role from your own account.');
            }
            if (!$newActive) {
                return back()->withInput()->with('error', 'You cannot deactivate your own active account.');
            }
        }

        if ($target->hasRole('admin') && ($newRole !== 'admin' || !$newActive)) {
            $otherActiveAdmins = User::query()
                ->where('role', 'admin')
                ->where('is_active', true)
                ->where('id', '!=', $target->id)
                ->exists();
            if (!$otherActiveAdmins) {
                return back()->withInput()->with('error', 'At least one active Super Admin account must remain.');
            }
        }

        $updatePayload = [
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'role' => $newRole,
            'team_id' => $newTeamId,
            'is_active' => $newActive,
        ];

        $passwordReset = false;
        if (!empty($data['password'])) {
            $updatePayload['password'] = Hash::make($data['password']);
            $passwordReset = true;
        }

        DB::transaction(function () use ($target, $updatePayload, $newRole, $newTeamId, $newActive): void {
            $target->update($updatePayload);

            if ($newRole === 'analyst') {
                AgentProfile::query()->where('user_id', $target->id)->delete();
            } elseif (!$newActive) {
                AgentProfile::query()->where('user_id', $target->id)->update([
                    'team_id' => $newTeamId,
                    'active' => false,
                    'accepts_new_leads' => false,
                ]);
            } else {
                AgentProfile::query()->where('user_id', $target->id)->update([
                    'team_id' => $newTeamId,
                ]);
            }
        });

        if (!$newActive) {
            $this->revokeUserSessions($target->id);
        }

        AuditService::log('user', $request->user()->id, 'team.user_updated', 'user', $target->id, [
            'role' => $newRole,
            'team_id' => $newTeamId,
            'is_active' => $newActive,
            'password_reset' => $passwordReset,
        ]);

        return redirect()->route('crm.team.index')->with('success', "Updated staff member {$target->name}.");
    }

    public function toggleUserActive(Request $request, int $id): RedirectResponse
    {
        if (!$request->user()->hasRole('admin')) {
            abort(403);
        }

        $target = User::query()->findOrFail($id);
        $nextActive = !$target->is_active;

        if ($target->id === $request->user()->id && !$nextActive) {
            return back()->with('error', 'You cannot deactivate your own active account.');
        }

        if ($target->hasRole('admin') && !$nextActive) {
            $otherActiveAdmins = User::query()
                ->where('role', 'admin')
                ->where('is_active', true)
                ->where('id', '!=', $target->id)
                ->exists();
            if (!$otherActiveAdmins) {
                return back()->with('error', 'At least one active Super Admin account must remain.');
            }
        }

        DB::transaction(function () use ($target, $nextActive): void {
            $target->update(['is_active' => $nextActive]);
            if (!$nextActive) {
                AgentProfile::query()->where('user_id', $target->id)->update([
                    'active' => false,
                    'accepts_new_leads' => false,
                ]);
            }
        });

        if (!$nextActive) {
            $this->revokeUserSessions($target->id);
        }

        AuditService::log(
            'user',
            $request->user()->id,
            $nextActive ? 'team.user_activated' : 'team.user_deactivated',
            'user',
            $target->id
        );

        return back()->with('success', $target->name . ($nextActive ? ' activated.' : ' deactivated and removed from active routing.'));
    }

    public function destroyUser(Request $request, int $id): RedirectResponse
    {
        if (!$request->user()->hasRole('admin')) {
            abort(403);
        }

        $target = User::query()->findOrFail($id);

        if ($target->id === $request->user()->id) {
            return back()->with('error', 'You cannot delete your own active account.');
        }

        if ($target->hasRole('admin') && $target->is_active) {
            $otherActiveAdmins = User::query()
                ->where('role', 'admin')
                ->where('is_active', true)
                ->where('id', '!=', $target->id)
                ->exists();
            if (!$otherActiveAdmins) {
                return back()->with('error', 'At least one active Super Admin account must remain.');
            }
        }

        $deletedName = $target->name;
        $deletedEmail = $target->email;

        $this->revokeUserSessions($target->id);

        DB::transaction(function () use ($target): void {
            AgentProfile::query()->where('user_id', $target->id)->delete();
            $target->delete();
        });

        AuditService::log('user', $request->user()->id, 'team.user_deleted', 'user', $id, [
            'deleted_email' => $deletedEmail,
        ]);

        return redirect()->route('crm.team.index')->with('success', "Deleted staff account {$deletedName}. Any previously assigned leads or conversations are now unassigned.");
    }

    private function revokeUserSessions(int $userId): void
    {
        if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $userId)->delete();
        }
    }
}
