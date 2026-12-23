<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        return view('home', [
            'categories' => Category::query()->active()->ordered()->withCount(['products' => fn ($q) => $q->listed()])->get(),
            'featured' => Product::query()->listed()->withStock()->with('category')
                ->orderByRaw("CASE WHEN badge IS NULL THEN 1 ELSE 0 END")->latest('id')->limit(8)->get(),
            'moq' => Setting::moq(),
        ]);
    }
}
