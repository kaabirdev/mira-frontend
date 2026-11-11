<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MenuController extends Controller
{
    public function index()
    {
        $menus = Menu::query()->orderBy('location')->orderBy('name')->get();

        return view('admin.menus.index', compact('menus'));
    }

    public function create()
    {
        return view('admin.menus.form', [
            'menu' => new Menu(['location' => 'header', 'is_active' => true, 'items' => []]),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $menu = Menu::query()->create($data);
        AuditLogger::log('menu.created', 'Created menu "'.$menu->name.'"', $menu);

        return redirect()->route('admin.menus.edit', $menu)->with('status', 'Menu created.');
    }

    public function edit(Menu $menu)
    {
        return view('admin.menus.form', compact('menu'));
    }

    public function update(Request $request, Menu $menu)
    {
        $menu->update($this->validated($request, $menu));
        AuditLogger::log('menu.updated', 'Updated menu "'.$menu->name.'"', $menu);

        return redirect()->route('admin.menus.edit', $menu)->with('status', 'Menu saved.');
    }

    public function destroy(Menu $menu)
    {
        $name = $menu->name;
        $menu->delete();
        AuditLogger::log('menu.deleted', 'Deleted menu "'.$name.'"');

        return redirect()->route('admin.menus.index')->with('status', 'Menu deleted.');
    }

    protected function validated(Request $request, ?Menu $menu = null): array
    {
        $data = $request->validate([
            'key' => ['required', 'alpha_dash', 'max:60', Rule::unique('menus', 'key')->ignore($menu?->id)],
            'name' => ['required', 'string', 'max:120'],
            'location' => ['required', Rule::in(['header', 'footer', 'sidebar', 'mobile'])],
            'is_active' => ['nullable', 'boolean'],
            'items' => ['nullable', 'array'],
            'items.*.label' => ['nullable', 'string', 'max:80'],
            'items.*.url' => ['nullable', 'string', 'max:255'],
            'items.*.enabled' => ['nullable', 'boolean'],
        ]);

        $items = collect($data['items'] ?? [])
            ->filter(fn ($item) => ! empty($item['label']))
            ->map(fn ($item) => [
                'label' => $item['label'],
                'url' => $item['url'] ?? '#',
                'enabled' => isset($item['enabled']) && $item['enabled'] ? true : false,
            ])
            ->values()
            ->all();

        return [
            'key' => $data['key'],
            'name' => $data['name'],
            'location' => $data['location'],
            'is_active' => $request->boolean('is_active'),
            'items' => $items,
        ];
    }
}
