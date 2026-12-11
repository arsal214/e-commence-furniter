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
                ['Add your US bank', 'Get paid daily for delivered orders.'],
            ],
            'features' => [
                ['Unlimited listings & variants', 'Sizes, colors, materials, each with its own price, stock and SKU.'],
                ['Bulk upload by CSV', 'Import hundreds of products at once from a spreadsheet.'],
                ['Daily payouts', 'Straight to your US bank for delivered orders.'],
                ['Your shipping, your way', 'Set your own rates and handling time.'],
                ['Coupons & sales', 'Create discount codes and store-wide sales.'],
                ['Sales analytics', 'Revenue, orders, views and best sellers at a glance.'],
                ['Your branded storefront', 'Banner, logo, story and policies, plus vacation mode.'],
                ['Tax handled', 'We collect sales tax as marketplace facilitator.'],
            ],
            'levels' => [
                ['New Seller', '$0', ['Payouts 3 days after delivery', 'Standard search placement']],
                ['Rising Seller', '$1,000', ['Payouts 2 days after delivery', 'Higher search placement', 'Rising badge on your store']],
                ['Top Seller', '$10,000', ['Payouts 1 day after delivery', 'Even higher search placement', 'Priority support']],
                ['Elite Seller', '$50,000', ['Same-day payouts after delivery', 'Top search placement', 'Fastest support']],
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
                ['What does it cost?', 'No monthly fee. We take ' . config('marketplace.commission_percent') . '% commission on each sale, and card processing is included in it. While promoted listings are on, the commission is 6%.'],
                ['How long does approval take?', 'Most applications are reviewed by our team within 1–2 business days. New products are also reviewed before they go live.'],
                ['When do I get paid?', 'Daily, for orders that have been delivered. Higher seller levels get paid sooner after delivery.'],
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
                'Daily payouts to your US bank', 'Coupons and store-wide sales', 'Sales analytics and inventory alerts',
                'Seller levels', 'Seller support and tutorials',
            ],
        ]);
    }
}
