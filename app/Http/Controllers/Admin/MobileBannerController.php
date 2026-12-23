<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\MobileBanner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MobileBannerController extends Controller
{
    public function index()
    {
        return view('admin.mobile-banners.index', ['banners' => MobileBanner::orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function create()
    {
        return view('admin.mobile-banners.form', ['banner' => new MobileBanner(['is_active' => true]), 'categories' => $this->categories()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, true);
        $data['image'] = $request->file('image')->store('mobile-banners', 'public');
        MobileBanner::create($data);

        return redirect()->route('admin.mobile-banners.index')->with('success', 'Banner added.');
    }

    public function edit(MobileBanner $mobile_banner)
    {
        return view('admin.mobile-banners.form', ['banner' => $mobile_banner, 'categories' => $this->categories()]);
    }

    public function update(Request $request, MobileBanner $mobile_banner)
    {
        $data = $this->validated($request, false);
        if ($request->hasFile('image')) {
            Storage::disk('public')->delete($mobile_banner->image);
            $data['image'] = $request->file('image')->store('mobile-banners', 'public');
        }
        $mobile_banner->update($data);

        return redirect()->route('admin.mobile-banners.index')->with('success', 'Banner updated.');
    }

    public function destroy(MobileBanner $mobile_banner)
    {
        Storage::disk('public')->delete($mobile_banner->image);
        $mobile_banner->delete();

        return redirect()->route('admin.mobile-banners.index')->with('success', 'Banner deleted.');
    }

    private function categories()
    {
        return Category::where('is_active', true)->whereNull('parent_id')->orderBy('name')->get(['name', 'slug']);
    }

    private function validated(Request $request, bool $imageRequired): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:160'],
            'button_text' => ['nullable', 'string', 'max:30'],
            'target_type' => ['required', 'in:none,category,product'],
            'target' => ['nullable', 'required_unless:target_type,none', 'string', 'max:255'],
            'image' => [$imageRequired ? 'required' : 'nullable', 'image', 'max:4096'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $data['sort_order'] = $data['sort_order'] ?? 0;
        if ($data['target_type'] === 'none') {
            $data['target'] = null;
        }
        unset($data['image']); // stored separately

        return $data;
    }
}
