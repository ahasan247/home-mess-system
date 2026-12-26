<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function members(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $query = DB::table('users')
            ->where('role', 'member')
            ->select('id', 'name', 'username', 'status', 'settlement_status', 'joined_on', 'left_on', 'created_at');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')
                  ->orWhere('username', 'like', '%'.$search.'%');
            });
        }

        return view('admin.members.index', [
            'members' => $query->orderBy('name')->orderBy('id')->paginate(12)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function createMember(): View
    {
        return view('admin.members.form', ['member' => null]);
    }

    public function storeMember(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'regex:/\A[a-zA-Z0-9._-]{3,80}\z/D', Rule::unique('users', 'username')],
            'password' => ['required', 'string', 'confirmed'],
            'joined_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $name = trim($data['name']);
        $username = trim($data['username']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Member name is required.']);
        }
        $this->validatePasswordBytes($data['password']);

        $actorId = (int) $request->attributes->get('mess_user')->id;

        try {
            DB::transaction(function () use ($request, $data, $name, $username, $actorId): void {
                $record = [
                    'name' => $name,
                    'username' => $username,
                    'password_hash' => Hash::make($data['password']),
                    'role' => 'member',
                    'status' => 'active',
                    'settlement_status' => 'not_required',
                    'joined_on' => $data['joined_on'] ?? now()->toDateString(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                $id = DB::table('users')->insertGetId($record);

                $this->audit($request, $actorId, 'member.created', 'users', $id, null, [
                    'name' => $name,
                    'username' => $username,
                    'role' => 'member',
                    'status' => 'active',
                    'joined_on' => $record['joined_on'],
                ]);
            }, 3);
        } catch (QueryException $e) {
            $this->handleDuplicate($e, 'username');
        }

        return redirect()->route('admin.members.index')->with('status', 'Member added successfully.');
    }

    public function editMember(int $member): View
    {
        $record = DB::table('users')->where('id', $member)->where('role', 'member')->first();
        abort_unless($record, 404);

        return view('admin.members.form', ['member' => $record]);
    }

    public function updateMember(Request $request, int $member): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => [
                'required',
                'regex:/\A[a-zA-Z0-9._-]{3,80}\z/D',
                Rule::unique('users', 'username')->ignore($member),
            ],
            'password' => ['nullable', 'string', 'confirmed'],
            'joined_on' => ['nullable', 'date_format:Y-m-d'],
            'left_on' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'status_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $name = trim($data['name']);
        $username = trim($data['username']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Member name is required.']);
        }
        if (isset($data['password'])) {
            $this->validatePasswordBytes($data['password']);
        }

        $actorId = (int) $request->attributes->get('mess_user')->id;
        try {
            DB::transaction(function () use ($request, $member, $data, $name, $username, $actorId): void {
                $old = DB::table('users')
                    ->where('id', $member)
                    ->where('role', 'member')
                    ->lockForUpdate()
                    ->first();
                abort_unless($old, 404);

                $statusChanged = $old->status !== $data['status'];
                $reason = trim((string) ($data['status_reason'] ?? ''));
                if ($statusChanged && $reason === '') {
                    throw ValidationException::withMessages([
                        'status_reason' => 'A reason is required when changing membership status.',
                    ]);
                }

                $update = [
                    'name' => $name,
                    'username' => $username,
                    'joined_on' => $data['joined_on'] ?? null,
                    'updated_at' => now(),
                ];

                if (isset($data['password'])) {
                    $update['password_hash'] = Hash::make($data['password']);
                }

                if ($statusChanged) {
                    if ($data['status'] === 'inactive') {
                        $update['status'] = 'inactive';
                        $update['settlement_status'] = 'pending';
                        $update['left_on'] = $data['left_on'] ?? now()->toDateString();
                    } else {
                        if ($old->settlement_status === 'settled') {
                            throw ValidationException::withMessages([
                                'status' => 'A fully settled membership cannot be automatically reactivated.',
                            ]);
                        }

                        if (DB::table('member_exit_settlements')
                            ->where('member_id', $member)
                            ->where('status', 'confirmed')
                            ->exists()) {
                            throw ValidationException::withMessages([
                                'status' => 'A member with a confirmed settlement cannot be automatically reactivated.',
                            ]);
                        }

                        $update['status'] = 'active';
                        $update['settlement_status'] = 'not_required';
                        $update['left_on'] = null;
                    }
                } elseif ($old->status === 'inactive' && ! empty($data['left_on'])) {
                    $update['left_on'] = $data['left_on'];
                }

                DB::table('users')->where('id', $member)->where('role', 'member')->update($update);

                $this->audit($request, $actorId, 'member.updated', 'users', $member, [
                    'name' => $old->name,
                    'username' => $old->username,
                    'status' => $old->status,
                    'settlement_status' => $old->settlement_status,
                    'joined_on' => $old->joined_on,
                    'left_on' => $old->left_on,
                ], [
                    'name' => $name,
                    'username' => $username,
                    'status' => $update['status'] ?? $old->status,
                    'settlement_status' => $update['settlement_status'] ?? $old->settlement_status,
                    'joined_on' => $update['joined_on'],
                    'left_on' => array_key_exists('left_on', $update) ? $update['left_on'] : $old->left_on,
                    'password_changed' => isset($data['password']),
                ], $reason ?: null);
            }, 3);
        } catch (QueryException $e) {
            $this->handleDuplicate($e, 'username');
        }

        return redirect()->route('admin.members.index')->with('status', 'Member updated successfully.');
    }

    public function menus(): View
    {
        return view('admin.menus.index', [
            'menus' => DB::table('menu_items')
                ->select('id', 'code', 'name', 'weight', 'is_active')
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storeMenu(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'regex:/\A[a-z][a-z0-9_]{1,39}\z/D', Rule::unique('menu_items', 'code')],
            'name' => ['required', 'string', 'max:100', Rule::unique('menu_items', 'name')],
            'weight' => ['required', 'regex:/\A\d{1,6}(?:\.\d{1,4})?\z/D'],
            'is_active' => ['required', Rule::in(['0', '1'])],
        ]);

        $name = trim($data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Menu name is required.']);
        }
        $this->validateWeight($data['weight']);
        $actorId = (int) $request->attributes->get('mess_user')->id;

        try {
            DB::transaction(function () use ($request, $data, $name, $actorId): void {
                $id = DB::table('menu_items')->insertGetId([
                    'code' => $data['code'],
                    'name' => $name,
                    'weight' => $data['weight'],
                    'is_active' => (int) $data['is_active'],
                    'created_by' => $actorId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->audit($request, $actorId, 'menu.created', 'menu_items', $id, null, [
                    'code' => $data['code'],
                    'name' => $name,
                    'weight' => $data['weight'],
                    'is_active' => (int) $data['is_active'],
                ]);
            }, 3);
        } catch (QueryException $e) {
            $this->handleDuplicate($e, 'code', 'Menu code or name is already in use.');
        }

        return redirect()->route('admin.menus.index')->with('status', 'Menu added successfully.');
    }

    public function editMenu(int $menu): View
    {
        $item = DB::table('menu_items')->where('id', $menu)->first();
        abort_unless($item, 404);

        return view('admin.menus.form', ['menu' => $item]);
    }

    public function updateMenu(Request $request, int $menu): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('menu_items', 'name')->ignore($menu)],
            'weight' => ['required', 'regex:/\A\d{1,6}(?:\.\d{1,4})?\z/D'],
            'is_active' => ['required', Rule::in(['0', '1'])],
        ]);

        $name = trim($data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Menu name is required.']);
        }
        $this->validateWeight($data['weight']);
        $actorId = (int) $request->attributes->get('mess_user')->id;

        try {
            DB::transaction(function () use ($request, $menu, $data, $name, $actorId): void {
                $old = DB::table('menu_items')->where('id', $menu)->lockForUpdate()->first();
                abort_unless($old, 404);

                DB::table('menu_items')->where('id', $menu)->update([
                    'name' => $name,
                    'weight' => $data['weight'],
                    'is_active' => (int) $data['is_active'],
                    'updated_at' => now(),
                ]);

                // Historical meal_sessions.applied_weight is intentionally unchanged.
                $this->audit($request, $actorId, 'menu.updated', 'menu_items', $menu, [
                    'code' => $old->code,
                    'name' => $old->name,
                    'weight' => $old->weight,
                    'is_active' => (int) $old->is_active,
                ], [
                    'code' => $old->code,
                    'name' => $name,
                    'weight' => $data['weight'],
                    'is_active' => (int) $data['is_active'],
                ]);
            }, 3);
        } catch (QueryException $e) {
            $this->handleDuplicate($e, 'name', 'Menu name already exists.');
        }

        return redirect()->route('admin.menus.index')->with('status', 'Menu updated successfully.');
    }

    private function validateWeight(string $weight): void
    {
        if (preg_match('/[1-9]/', $weight) !== 1) {
            throw ValidationException::withMessages(['weight' => 'Menu weight must be greater than zero.']);
        }
    }

    private function validatePasswordBytes(string $password): void
    {
        // bcrypt reads at most 72 bytes; reject longer input rather than silently truncating.
        if (strlen($password) > 72) {
            throw ValidationException::withMessages(['password' => 'Password cannot exceed 72 bytes.']);
        }
    }

    private function handleDuplicate(QueryException $e, string $field, string $message = 'Username already exists.'): never
    {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
            throw ValidationException::withMessages([$field => $message]);
        }

        throw $e;
    }

    private function audit(
        Request $request,
        int $actorId,
        string $action,
        string $entityType,
        int $entityId,
        ?array $oldData,
        array $newData,
        ?string $reason = null
    ): void {
        DB::table('audit_logs')->insert([
            'actor_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_data' => $oldData === null ? null : json_encode($oldData, JSON_THROW_ON_ERROR),
            'new_data' => json_encode($newData, JSON_THROW_ON_ERROR),
            'reason' => $reason,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
