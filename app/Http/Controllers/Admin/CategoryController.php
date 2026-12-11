<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $categories = Category::with('parent')->withCount(['products', 'children'])
            ->when($request->filled('parent'), fn ($q) => $request->parent === 'top' ? $q->whereNull('parent_id') : $q->where('parent_id', $request->parent))
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%' . $request->q . '%'))
            ->orderByRaw('COALESCE(parent_id, id), parent_id IS NOT NULL, name')
            ->paginate(50)->withQueryString();

        return view('admin.categories.index', ['categories' => $categories, 'parents' => $this->parents()]);
    }

    public function create(Request $request)
    {
        return view('admin.categories.create', ['parents' => $this->parents(), 'parentId' => $request->integer('parent') ?: null]);
    }

    /** Only top-level categories can hold subcategories: the tree is two levels deep. */
    protected function parents(?Category $except = null)
    {
        return Category::whereNull('parent_id')->when($except, fn ($q) => $q->whereKeyNot($except->id))->orderBy('name')->get(['id', 'name']);
    }

    protected function rules(?Category $category = null): array
    {
        $parentId = request('parent_id') ?: null;

        return [
            'parent_id'        => ['nullable', Rule::exists('categories', 'id')->whereNull('parent_id'),
                                   // A category that has its own subcategories cannot become one.
                                   function ($attr, $value, $fail) use ($category) {
                                       if ($value && $category && ($value == $category->id || $category->children()->exists())) {
                                           $fail('A category with subcategories cannot be moved under another category.');
                                       }
                                   }],
            'name'             => ['required', 'string', 'max:255',
                                   Rule::unique('categories', 'name')->where(fn ($q) => $parentId ? $q->where('parent_id', $parentId) : $q->whereNull('parent_id'))->ignore($category?->id)],
            'description'      => ['nullable', 'string'],
            'meta_title'       => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'image'            => ['nullable', 'image', 'max:2048'],
            'is_active'        => ['nullable', 'boolean'],
            'specifics_text'   => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        $data['parent_id'] = $data['parent_id'] ?? null;
        // One field name per line; empty means "use the parent's".
        $data['specifics'] = collect(preg_split('/\r?\n|,/', $data['specifics_text'] ?? ''))->map(fn ($l) => trim($l))->filter()->unique()->take(30)->values()->all() ?: null;
        unset($data['specifics_text']);
        $data['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('categories', 'public');
        }

        Category::create($data);

        return redirect()->route('admin.categories.index')
                         ->with('success', 'Category created successfully.');
    }

    public function edit(Category $category)
    {
        return view('admin.categories.edit', ['category' => $category, 'parents' => $this->parents($category)]);
    }

    public function update(Request $request, Category $category)
    {
        $data = $request->validate($this->rules($category));

        $data['parent_id'] = $data['parent_id'] ?? null;
        // One field name per line; empty means "use the parent's".
        $data['specifics'] = collect(preg_split('/\r?\n|,/', $data['specifics_text'] ?? ''))->map(fn ($l) => trim($l))->filter()->unique()->take(30)->values()->all() ?: null;
        unset($data['specifics_text']);
        $data['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('image')) {
            // Delete old image and store the new one
            if ($category->image && \Storage::disk('public')->exists($category->image)) {
                \Storage::disk('public')->delete($category->image);
            }
            $data['image'] = $request->file('image')->store('categories', 'public');
        } elseif ($request->boolean('remove_image') && $category->image) {
            // Admin checked "Remove image" with no replacement
            if (\Storage::disk('public')->exists($category->image)) {
                \Storage::disk('public')->delete($category->image);
            }
            $data['image'] = null;
        }

        $category->update($data);

        return redirect()->route('admin.categories.index')
                         ->with('success', 'Category updated successfully.');
    }

    public function destroy(Category $category)
    {
        if ($category->products()->count() > 0) {
            return back()->with('error', 'Cannot delete category with associated products.');
        }
        if ($category->children()->exists()) {
            return back()->with('error', 'Delete or move its subcategories first.');
        }

        if ($category->image && \Storage::disk('public')->exists($category->image)) {
            \Storage::disk('public')->delete($category->image);
        }

        $category->delete();

        return redirect()->route('admin.categories.index')
                         ->with('success', 'Category deleted successfully.');
    }
}
