<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;

class LandingController extends Controller
{
    public function index()
    {
        return view('seller.landing', [
            'steps' => [
                ['Create your account', 'Name, business email, phone and password.'],
                ['Verify your email', 'Enter the 6-digit code we send you.'],
                ['Add business details', 'Legal name, EIN and registration certificate.'],
                ['Verify the owner', 'Name, contact details and a government photo ID.'],
                ['Add your US bank', 'Get paid daily, weekly or monthly for delivered orders.'],
            ],
            'features' => [
                ['Unlimited listings & variants', 'Sizes, colors, materials, each with its own price, stock and SKU.'],
                ['Bulk upload by CSV', 'Import hundreds of products at once from a spreadsheet.'],
                ['Flexible payouts', 'Daily, weekly or monthly, straight to your US bank.'],
                ['Your shipping, your way', 'Set your own rates and handling time.'],
                ['Coupons & sales', 'Create discount codes and store-wide sales.'],
                ['Sales analytics', 'Revenue, orders, views and best sellers at a glance.'],
                ['Your branded storefront', 'Banner, logo, story and policies, plus vacation mode.'],
                ['Tax handled', 'We collect sales tax as marketplace facilitator.'],
            ],
            'levels' => [
                ['New Seller', '$0', ['Standard search placement']],
                ['Rising Seller', '$1,000', ['Higher search placement', 'Rising badge on your store']],
                ['Top Seller', '$10,000', ['Even higher search placement', 'Priority support']],
                ['Elite Seller', '$50,000', ['Top search placement', 'Fastest support']],
            ],
            'needs' => [
                ['US-registered business', 'LLC, corporation, partnership or sole proprietorship'],
                ['EIN', 'Your federal Employer Identification Number'],
                ['Registration certificate', 'Articles of organization or state business license'],
                ['Owner details', 'Name, email, phone, date of birth and photo ID'],
                ['US bank account', "In your business's name, for payouts"],
                ['Verified email', "We'll send a 6-digit code"],
            ],
            'faq' => [
                ['What does it cost?', 'No monthly fee. We take ' . config('marketplace.commission_percent') . '% commission on each sale, and card processing is included in it. While promoted listings are on, the commission is ' . (config('marketplace.commission_percent') + config('marketplace.promoted_percent')) . '%.'],
                ['How long does approval take?', 'Most applications are reviewed by our team within 1–2 business days. New products are also reviewed before they go live.'],
                ['When do I get paid?', 'Money for an order is released ' . \App\Models\Seller::HOLD_DAYS . ' days after it is delivered. You choose daily, weekly (Monday) or monthly (the 1st) payouts.'],
                ['Can I sell outside the US?', 'Not yet. Peyton Ghalib is US-only for both sellers and shoppers.'],
                ['Who handles returns?', 'You set your return window (14, 30 or 60 days) and who pays return shipping. Damaged or wrong items must always be accepted at your cost.'],
            ],
        ]);
    }

    public function pricing()
    {
        return view('seller.pricing', [
            'includes' => [
                'No monthly fee', 'Card processing included in the commission', 'Unlimited products and variants',
                'Daily, weekly or monthly payouts to your US bank', 'Coupons and store-wide sales', 'Sales analytics and inventory alerts',
                'Seller levels', 'Seller support and tutorials',
            ],
        ]);
    }
}
