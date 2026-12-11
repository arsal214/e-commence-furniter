<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** The marketplace category tree. Adds only; never touches existing categories, so it is safe to re-run. */
class MarketplaceCategorySeeder extends Seeder
{
    // Top level modelled on the eBay / Amazon / Walmart department lists. Existing names stay so their slugs keep matching.
    public const TREE = [
        'Electronics' => ['TV & Video', 'Headphones', 'Speakers & Audio', 'Smart Home', 'Wearable Tech', 'Drones', 'Batteries & Chargers', 'Cables & Adapters'],
        'Computers & Tablets' => ['Laptops', 'Desktops', 'Tablets & eReaders', 'Monitors', 'Keyboards & Mice', 'Storage & Memory', 'Networking', 'Printers & Ink', 'PC Components'],
        'Cell Phones & Accessories' => ['Smartphones', 'Cases & Covers', 'Screen Protectors', 'Chargers & Cables', 'Power Banks', 'Phone Mounts & Holders'],
        'Video Games & Consoles' => ['Consoles', 'Games', 'Controllers', 'Gaming Headsets', 'Gaming Chairs', 'VR'],
        'Cameras & Photo' => ['Digital Cameras', 'Lenses', 'Action Cameras', 'Security Cameras', 'Tripods & Supports', 'Lighting & Studio', 'Camera Bags'],
        'Fashion' => ['Bags', 'Outerwear', 'Shoes', 'Tops', 'Accessories', "Women's Clothing", "Men's Clothing", "Kids' Clothing", 'Dresses', 'Jeans & Pants', 'Activewear', 'Sleepwear', 'Swimwear', 'Sunglasses', 'Hats & Caps', 'Belts & Wallets'],
        'Jewelry' => ['Necklaces', 'Earrings', 'Rings', 'Bracelets', 'Watches', 'Fine Jewelry', 'Fashion Jewelry', "Men's Jewelry"],
        'Furniture' => ['Living Room', 'Bedroom', 'Dining Room', 'Office Furniture', 'Kids Furniture', 'Outdoor Furniture', 'Sofas & Couches', 'Beds & Headboards', 'Tables', 'Chairs', 'Mattresses', 'Storage & Shelving'],
        'Home & Kitchen' => ['Dinnerware', 'Bedding', 'Cookware', 'Décor', 'Storage', 'Kitchen Utensils', 'Bakeware', 'Small Kitchen Appliances', 'Bath', 'Rugs', 'Curtains', 'Lighting', 'Wall Art', 'Cleaning Supplies'],
        'Appliances' => ['Refrigerators', 'Washers & Dryers', 'Microwaves', 'Air Conditioners', 'Heaters', 'Vacuums', 'Air Purifiers', 'Fans'],
        'Home Improvement & Tools' => ['Power Tools', 'Hand Tools', 'Hardware', 'Electrical', 'Plumbing', 'Paint', 'Building Supplies', 'Safety & Security'],
        'Garden & Outdoor' => ['Plants & Seeds', 'Gardening Tools', 'Grills & Outdoor Cooking', 'Patio', 'Lawn Mowers', 'Outdoor Lighting', 'Pools & Hot Tubs'],
        'Beauty & Health' => ['Skincare', 'Hair', 'Makeup', 'Wellness', 'Fragrance', 'Nail Care', 'Shaving & Grooming', 'Oral Care', 'Vitamins & Supplements', 'Medical Supplies'],
        'Health & Household' => ['Household Supplies', 'Laundry', 'Paper & Plastic', 'Personal Care', 'Sexual Wellness', 'Mobility Aids'],
        'Grocery & Gourmet Food' => ['Snacks', 'Beverages', 'Coffee & Tea', 'Pantry Staples', 'Candy & Chocolate', 'Spices & Seasonings'],
        'Baby' => ['Nursery', 'Feeding', 'Clothing', 'Gear', 'Diapering', 'Strollers', 'Car Seats', 'Baby Safety', 'Baby Toys'],
        'Toys & Games' => ['Learning', 'STEM', 'Puzzles', 'Outdoor play', 'Action Figures', 'Dolls & Accessories', 'Board Games', 'Building Toys', 'Remote Control Toys', 'Stuffed Animals'],
        'Pet Supplies' => ['Beds', 'Toys', 'Grooming', 'Feeding', 'Dog Supplies', 'Cat Supplies', 'Fish & Aquatic', 'Bird Supplies', 'Small Animals', 'Collars & Leashes'],
        'Sports & Outdoors' => ['Hydration', 'Camping', 'Fitness', 'Cycling', 'Hiking', 'Fishing', 'Hunting', 'Team Sports', 'Golf', 'Water Sports', 'Winter Sports', 'Yoga'],
        'Automotive' => ['Interior', 'Exterior', 'Tools', 'Car Electronics', 'Parts', 'Tires & Wheels', 'Oils & Fluids', 'Motorcycle', 'Car Care'],
        'Books' => ['Fiction', 'Non-fiction', "Children's Books", 'Textbooks', 'Comics & Graphic Novels', 'Cookbooks', 'Self-help'],
        'Movies & Music' => ['Movies', 'TV Shows', 'CDs', 'Vinyl Records'],
        'Musical Instruments' => ['Guitars', 'Keyboards & Pianos', 'Drums & Percussion', 'Wind Instruments', 'DJ & Studio Equipment', 'Instrument Accessories'],
        'Office Products' => ['Office Supplies', 'School Supplies', 'Paper', 'Pens & Writing', 'Desk Organizers', 'Calendars & Planners'],
        'Arts, Crafts & Sewing' => ['Painting & Drawing', 'Sewing', 'Knitting & Crochet', 'Scrapbooking', 'Beading & Jewelry Making', 'Craft Supplies'],
        'Collectibles & Art' => ['Trading Cards', 'Coins & Paper Money', 'Stamps', 'Sports Memorabilia', 'Antiques', 'Art Prints', 'Figurines'],
        'Business & Industrial' => ['Packaging & Shipping', 'Restaurant & Food Service', 'Medical & Lab', 'Retail & Store Fixtures', 'Heavy Equipment', 'Test & Measurement'],
        'Luggage & Travel' => ['Suitcases', 'Backpacks', 'Travel Accessories', 'Duffel Bags'],
        'Party Supplies' => ['Balloons', 'Decorations', 'Tableware', 'Costumes', 'Gift Wrap'],
        'Seasonal & Holiday' => ['Fall Décor', 'Halloween', 'Holiday', 'Christmas', 'Easter', 'Valentine\'s Day'],
        'Handmade' => ['Ceramics', 'Woodwork', 'Textiles', 'Candles', 'Soaps', 'Handmade Jewelry'],
    ];

    /** Item-specific fields per top category; subcategories inherit them. Set only where none are saved yet. */
    public const SPECIFICS = [
        'Electronics' => ['Brand', 'Model', 'Color', 'Connectivity', 'Power source', 'Warranty'],
        'Computers & Tablets' => ['Brand', 'Model', 'Processor', 'RAM', 'Storage', 'Screen size', 'Operating system'],
        'Cell Phones & Accessories' => ['Brand', 'Model', 'Compatible with', 'Storage', 'Color', 'Network'],
        'Video Games & Consoles' => ['Platform', 'Brand', 'Genre', 'Age rating', 'Region'],
        'Cameras & Photo' => ['Brand', 'Model', 'Megapixels', 'Lens mount', 'Color'],
        'Fashion' => ['Brand', 'Size', 'Color', 'Material', 'Department', 'Style'],
        'Jewelry' => ['Metal', 'Main stone', 'Ring size', 'Length', 'Brand'],
        'Furniture' => ['Brand', 'Material', 'Color', 'Dimensions (W x D x H)', 'Assembly required', 'Room'],
        'Home & Kitchen' => ['Brand', 'Material', 'Color', 'Dimensions', 'Care instructions'],
        'Appliances' => ['Brand', 'Model', 'Power (watts)', 'Voltage', 'Capacity', 'Color'],
        'Home Improvement & Tools' => ['Brand', 'Model', 'Power source', 'Voltage', 'Material'],
        'Garden & Outdoor' => ['Brand', 'Material', 'Color', 'Dimensions', 'Power source'],
        'Beauty & Health' => ['Brand', 'Size', 'Skin / hair type', 'Scent', 'Ingredients'],
        'Health & Household' => ['Brand', 'Size', 'Count', 'Scent'],
        'Grocery & Gourmet Food' => ['Brand', 'Weight', 'Flavor', 'Dietary', 'Best before'],
        'Baby' => ['Brand', 'Age range', 'Color', 'Material', 'Safety standard'],
        'Toys & Games' => ['Brand', 'Age range', 'Number of players', 'Material', 'Batteries required'],
        'Pet Supplies' => ['Brand', 'Pet type', 'Size', 'Material', 'Flavor'],
        'Sports & Outdoors' => ['Brand', 'Size', 'Color', 'Material', 'Sport'],
        'Automotive' => ['Brand', 'Part number', 'Fits make', 'Fits model', 'Fits year', 'Placement'],
        'Books' => ['Author', 'Format', 'Language', 'Publisher', 'Publication year', 'ISBN'],
        'Movies & Music' => ['Artist / Director', 'Format', 'Genre', 'Release year'],
        'Musical Instruments' => ['Brand', 'Model', 'Material', 'Color', 'Handedness'],
        'Office Products' => ['Brand', 'Color', 'Size', 'Count'],
        'Arts, Crafts & Sewing' => ['Brand', 'Material', 'Color', 'Count'],
        'Collectibles & Art' => ['Year', 'Artist / Maker', 'Material', 'Certification', 'Original or reproduction'],
        'Business & Industrial' => ['Brand', 'Model', 'Power source', 'Dimensions'],
        'Luggage & Travel' => ['Brand', 'Size', 'Material', 'Color', 'Capacity'],
        'Party Supplies' => ['Theme', 'Color', 'Count', 'Occasion'],
        'Seasonal & Holiday' => ['Holiday', 'Material', 'Color', 'Dimensions'],
        'Handmade' => ['Materials', 'Made by', 'Color', 'Dimensions', 'Personalization'],
    ];

    public function run(): void
    {
        foreach (self::TREE as $parentName => $subs) {
            $parent = Category::firstOrCreate(['slug' => Str::slug($parentName)], ['name' => $parentName, 'is_active' => true]);
            if (! $parent->specifics && isset(self::SPECIFICS[$parentName])) {
                $parent->update(['specifics' => self::SPECIFICS[$parentName]]);
            }

            foreach ($subs as $sub) {
                // Slug is prefixed with the parent so "Toys" under Pet Supplies and Toys & Games stay distinct.
                $slug = Str::slug($parentName . ' ' . $sub);
                Category::firstOrCreate(['slug' => $slug], ['name' => $sub, 'parent_id' => $parent->id, 'is_active' => true]);
            }
        }
    }
}
