<?php

namespace App\Http\Controllers;

use App\Models\PermissionTemplate;
use App\Models\User;
use App\Models\UserPagePermission;
use App\Support\PermissionGroups;
use App\Support\RoleTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserManagementController extends Controller
{
    public function index()
    {
        $users = User::orderBy('name')->get();

        return view('settings.users.index', compact('users'));
    }

    public function create()
    {
        $templates = RoleTemplates::all();

        return view('settings.users.create', compact('templates'));
    }

    public function store(Request $request)
    {
        $templateKeys = implode(',', array_keys(RoleTemplates::all()));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', 'min:8'],
            'role' => ['required', 'in:admin,user'],
            'permission_template' => ['required', 'in:'.$templateKeys],
        ]);

        $templateKey = $data['permission_template'] ?? null;
        unset($data['permission_template']);

        // Selecting Super Admin template forces admin role
        if ($templateKey === 'super_admin') {
            $data['role'] = 'admin';
        }

        $data['password'] = Hash::make($data['password']);
        $user = User::create($data);

        try {
            if ($templateKey === 'super_admin' || $user->isAdmin()) {
                $user->pagePermissions()->delete();
            } else {
                RoleTemplates::applyToUser($user, $templateKey ?: 'spectator');
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()
            ->route('settings.users.index')
            ->with('success', 'User created successfully.')
            ->with('swal_title', 'Saved');
    }

    public function edit(User $user)
    {
        $templates = RoleTemplates::all();

        return view('settings.users.edit', compact('user', 'templates'));
    }

    public function update(Request $request, User $user)
    {
        $templateKeys = implode(',', array_keys(RoleTemplates::all()));

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'role' => ['required', 'in:admin,user'],
            'permission_template' => ['nullable', 'in:'.$templateKeys],
        ];
        if ($request->filled('password')) {
            $rules['password'] = ['confirmed', 'min:8'];
        }
        $data = $request->validate($rules);

        $templateKey = $data['permission_template'] ?? null;
        unset($data['permission_template']);

        if ($templateKey === 'super_admin') {
            $data['role'] = 'admin';
        }

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }
        $user->update($data);

        if ($templateKey) {
            RoleTemplates::applyToUser($user->fresh(), $templateKey);
        } elseif ($user->fresh()->isAdmin()) {
            $user->pagePermissions()->delete();
        }

        return redirect()
            ->route('settings.users.index')
            ->with('success', 'User updated successfully.')
            ->with('swal_title', 'Saved');
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return redirect()
                ->route('settings.users.index')
                ->with('error', 'You cannot delete your own account.')
                ->with('swal_title', 'Error');
        }
        $user->delete();

        return redirect()
            ->route('settings.users.index')
            ->with('success', 'User deleted successfully.')
            ->with('swal_title', 'Deleted');
    }

    public function permissions(User $user)
    {
        $pages = config('pages.list', []);
        $permissionGroups = PermissionGroups::forPermissionsMatrix();
        $permissions = [];
        foreach (array_keys($pages) as $slug) {
            $permissions[$slug] = $user->getPagePermission($slug);
        }
        // Coming back from "Save as Template": keep checkbox changes not yet saved to this user
        if (old('from_template_form') && ! $user->isAdmin()) {
            $submitted = RoleTemplates::permissionsFromInput((array) old('permissions', []));
            foreach ($submitted as $slug => $flags) {
                $permissions[$slug] = array_merge($permissions[$slug], $flags);
            }
        }
        $templates = RoleTemplates::all();
        $templatePermissions = [];
        foreach (array_keys($templates) as $key) {
            $templatePermissions[$key] = RoleTemplates::buildPermissions($key);
        }

        return view('settings.users.permissions', compact(
            'user',
            'pages',
            'permissions',
            'permissionGroups',
            'templates',
            'templatePermissions'
        ));
    }

    public function updatePermissions(Request $request, User $user)
    {
        $templateKeys = implode(',', array_keys(RoleTemplates::all()));

        $request->validate([
            'apply_template' => ['nullable', 'in:'.$templateKeys],
        ]);

        if ($request->filled('apply_template')) {
            $key = $request->input('apply_template');
            $label = RoleTemplates::get($key)['label'] ?? 'template';
            RoleTemplates::applyToUser($user, $key);

            if ($key === 'super_admin') {
                return redirect()
                    ->route('settings.users.index')
                    ->with('success', $user->name.' is now a Super Admin with full access.')
                    ->with('swal_title', 'Template applied');
            }

            return redirect()
                ->route('settings.users.permissions', $user)
                ->with('success', 'Applied "'.$label.'" template. Review the checkboxes and click Save Permissions if you need further tweaks.')
                ->with('swal_title', 'Template applied');
        }

        if ($user->isAdmin()) {
            return redirect()
                ->route('settings.users.index')
                ->with('info', 'Super Admins always have full access.');
        }

        $matrix = RoleTemplates::permissionsFromInput((array) $request->input('permissions', []));
        foreach ($matrix as $slug => $flags) {
            UserPagePermission::updateOrCreate(
                ['user_id' => $user->id, 'page_slug' => $slug],
                $flags
            );
        }

        return redirect()
            ->route('settings.users.index')
            ->with('success', 'Permissions updated for '.$user->name.'.')
            ->with('swal_title', 'Saved');
    }

    /**
     * Save the permission matrix on screen as a reusable template (new, or replacing a saved one).
     * The user whose page it was saved from is not changed.
     */
    public function storeTemplate(Request $request, User $user)
    {
        $builtInNames = array_map(
            fn (array $t) => mb_strtolower($t['label']),
            RoleTemplates::builtIn()
        );

        $data = $request->validate([
            'template_id' => ['nullable', 'integer', 'exists:permission_templates,id'],
            'template_name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('permission_templates', 'name')->ignore($request->input('template_id')),
                function ($attribute, $value, $fail) use ($builtInNames) {
                    if (in_array(mb_strtolower((string) $value), $builtInNames, true)) {
                        $fail('That name is used by a built-in template.');
                    }
                },
            ],
            'template_description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
        ], [
            'template_name.unique' => 'A template with this name already exists. Choose it under "Save as" to replace it.',
        ], [
            'template_name' => 'template name',
            'template_description' => 'description',
        ]);

        $template = empty($data['template_id'])
            ? new PermissionTemplate()
            : PermissionTemplate::findOrFail($data['template_id']);

        $template->fill([
            'name' => $data['template_name'],
            'description' => $data['template_description'] ?? null,
            'permissions' => RoleTemplates::permissionsFromInput($data['permissions'] ?? []),
        ])->save();

        return redirect()
            ->route('settings.users.permissions', $user)
            ->withInput($request->only('permissions', 'from_template_form'))
            ->with('success', 'Template "'.$template->name.'" saved. You can now use it for other users. If you changed checkboxes for '.$user->name.', click Save Permissions to apply them.')
            ->with('swal_title', 'Template saved');
    }

    public function destroyTemplate(PermissionTemplate $template)
    {
        $name = $template->name;
        $template->delete();

        return redirect()
            ->back()
            ->with('success', 'Template "'.$name.'" deleted. Users who already have these permissions keep them.')
            ->with('swal_title', 'Deleted');
    }
}
