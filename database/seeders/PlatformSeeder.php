<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\CmsBlock;
use App\Models\Coupon;
use App\Models\CrmActivity;
use App\Models\CrmLead;
use App\Models\OrderItem;
use App\Models\Permission;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\User;
use App\Models\VendorProfile;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now('Asia/Kolkata');

        // 1. Roles & Permissions
        $roles = [
            'super_admin' => ['display_name' => 'Super Admin', 'description' => 'Platform owner with full control'],
            'vendor' => ['display_name' => 'Vendor', 'description' => 'Independent shop seller'],
            'customer' => ['display_name' => 'Customer', 'description' => 'Marketplace shopper'],
        ];

        $roleModels = [];
        foreach ($roles as $name => $meta) {
            $roleModels[$name] = Role::updateOrCreate(['name' => $name], $meta);
        }

        $permissions = [
            ['name' => 'admin.manage_vendors', 'display_name' => 'Manage Vendors & KYC', 'module' => 'admin'],
            ['name' => 'admin.manage_shops', 'display_name' => 'Manage Shops', 'module' => 'admin'],
            ['name' => 'admin.manage_categories', 'display_name' => 'Manage Categories', 'module' => 'admin'],
            ['name' => 'admin.manage_orders', 'display_name' => 'View All Orders', 'module' => 'admin'],
            ['name' => 'admin.manage_settings', 'display_name' => 'Manage Platform Settings', 'module' => 'admin'],
            ['name' => 'vendor.manage_shop', 'display_name' => 'Manage Own Shop', 'module' => 'vendor'],
            ['name' => 'vendor.manage_products', 'display_name' => 'Manage Own Products', 'module' => 'vendor'],
            ['name' => 'vendor.manage_orders', 'display_name' => 'Manage Own Orders', 'module' => 'vendor'],
            ['name' => 'customer.place_orders', 'display_name' => 'Place Orders & Reviews', 'module' => 'customer'],
        ];

        $permModels = [];
        foreach ($permissions as $perm) {
            $permModels[$perm['name']] = Permission::updateOrCreate(['name' => $perm['name']], $perm);
        }

        $roleModels['super_admin']->permissions()->sync(collect($permModels)->pluck('id'));
        $roleModels['vendor']->permissions()->sync([
            $permModels['vendor.manage_shop']->id,
            $permModels['vendor.manage_products']->id,
            $permModels['vendor.manage_orders']->id,
        ]);
        $roleModels['customer']->permissions()->sync([
            $permModels['customer.place_orders']->id,
        ]);

        // 2. Platform Settings (Owner: RIYANSH TECH SOLUTIONS / Praveen Singh)
        $settings = [
            ['marketplace_name', 'RIYANSH LIVING', 'string', 'branding', 'Marketplace Name'],
            ['tagline', 'HOME DECOR • WOODEN CRAFTS • HANDMADE', 'string', 'branding', 'Brand Tagline'],
            ['owner_company', 'RIYANSH TECH SOLUTIONS', 'string', 'branding', 'Company Name'],
            ['admin_shop_name', 'Riyansh Craft Studio', 'string', 'admin_details', 'Shop Name'],
            ['admin_name', 'Praveen Singh', 'string', 'admin_details', 'Platform Admin Name'],
            ['admin_address', '14 Ahirkhedi, Hawabangla, Indore', 'string', 'admin_details', 'Business Address'],
            ['admin_city', 'Indore', 'string', 'admin_details', 'City'],
            ['admin_state', 'Madhya Pradesh', 'string', 'admin_details', 'State'],
            ['admin_pincode', '452012', 'string', 'admin_details', 'PIN Code'],
            ['admin_phone', '9203861341', 'string', 'admin_details', 'Admin Contact Phone'],
            ['support_email', 'support@anubhavorbit.co.in', 'string', 'admin_details', 'Support Email'],
            ['timezone', 'Asia/Kolkata', 'string', 'system', 'Platform Timezone'],
            ['platform_price_flat', '0', 'float', 'commerce', 'Website Platform Price Add-on (₹ flat added per unit on website)'],
            ['platform_price_percent', '0', 'float', 'commerce', 'Website Platform Markup (% added to product price on website)'],
            ['platform_commission_percent', '0', 'float', 'finance', 'Order Commission %'],
            ['payouts_enabled', '1', 'boolean', 'finance', 'Enable Vendor Payout Requests'],
        ];

        foreach ($settings as [$key, $value, $type, $group, $label]) {
            PlatformSetting::setValue($key, $value, $type, $group, $label);
        }

        // 3. Super Admin Account (Praveen Singh - Riyansh Tech Solution Shop)
        $admin = User::updateOrCreate(
            ['email' => 'admin@riyanshliving.com'],
            [
                'name' => 'Praveen Singh',
                'phone' => '9203861341',
                'password' => Hash::make('Password@123'),
                'status' => 'active',
                'address' => '14 Ahirkhedi, Hawabangla, Indore',
                'city' => 'Indore',
                'state' => 'Madhya Pradesh',
                'pincode' => '452012',
                'email_verified_at' => $now,
                'phone_verified_at' => $now,
            ]
        );
        $admin->roles()->sync([$roleModels['super_admin']->id]);

        // 4. Dynamic Product Categories (Amazon / Flipkart / Meesho Indian Home & Craft Tree)
        $categoryTree = [
            [
                'name' => 'Macrame Products',
                'slug' => 'macrame-products',
                'desc' => 'Handcrafted cotton cord decor, boho hangings, and artisan knots.',
                'children' => [
                    ['Macrame Wall Hanging', 'macrame-wall-hanging', 'Boho wall tapestries, woven mirrors, and living room centerpieces.'],
                    ['Macrame Jhalar', 'macrame-jhalar', 'Traditional festive doorways, torans, and jhalars.'],
                    ['Macrame Plant Hangers', 'macrame-plant-hangers', 'Single and multi-tier cotton cord ceiling & wall pot holders.'],
                    ['Macrame Table Runners & Coasters', 'macrame-table-runners-coasters', 'Woven dining table runners, placemats, and knotted coasters.'],
                    ['Macrame Shelves & Organizers', 'macrame-shelves-organizers', 'Floating wooden shelves suspended on 4mm cotton cords and wall pockets.'],
                    ['Macrame Curtain Tiebacks & Hammocks', 'macrame-curtain-tiebacks', 'Handmade boho curtain holdbacks, dreamcatchers, and swing hammocks.'],
                ],
            ],
            [
                'name' => 'Wooden Crafts',
                'slug' => 'wooden-crafts',
                'desc' => 'Hand-carved solid Sheesham, teak & mango wood decor and utilities.',
                'children' => [
                    ['Wooden Home Decor', 'wooden-home-decor', 'Sheesham & teak accent pieces for warm interiors.'],
                    ['Wooden Furniture', 'wooden-furniture', 'Artisan stools, side tables, chowkis, and accent benches.'],
                    ['Wooden Office Accessories', 'wooden-office-accessories', 'Executive stationery, pen trays, and desk tools.'],
                    ['Wooden Desk Organizers', 'wooden-desk-organizers', 'Multi-compartment organizers for clutter-free desks.'],
                    ['Laptop Stands', 'laptop-stands', 'Ergonomic solid wood risers for modern workspaces.'],
                    ['Mobile Stands', 'mobile-stands', 'Hand-finished wooden phone & tablet docks.'],
                    ['Wooden Keyholders & Chowkis', 'wooden-keyholders-chowkis', 'Carved wall key racks, traditional bajots, and pooja chowkis.'],
                    ['Wooden Jewelry & Keepsake Boxes', 'wooden-jewelry-boxes', 'Hand-carved trinket chests, bangle boxes, and vintage storage.'],
                ],
            ],
            [
                'name' => 'Home Decor & Wall Art',
                'slug' => 'home-decor-wall-art',
                'desc' => 'Wall art, decorative mirrors, clocks, figurines, and spatial styling.',
                'children' => [
                    ['Wall Hangings & Panels', 'wall-hangings-panels', 'Artisan wall sculptures, metal-wood panels, and fabric tapestries.'],
                    ['Wall Paintings & Artwork', 'wall-paintings-artwork', 'Canvas frames, Madhubani/Warli art, and multi-panel murals.'],
                    ['Wall Clocks & Mirrors', 'wall-clocks-mirrors', 'Handcrafted wooden wall clocks and boho decorative mirrors.'],
                    ['Photo Frames & Collages', 'photo-frames-collages', 'Carved wood table frames and multi-photo gallery collages.'],
                    ['Showpieces & Figurines', 'showpieces-figurines', 'Crafted tabletop statues, animal figures, and vintage collectibles.'],
                    ['Wall Shelves & Key Holders', 'wall-shelves-key-holders', 'Floating display ledges, corner racks, and decorative coat hooks.'],
                ],
            ],
            [
                'name' => 'Kitchen & Dining',
                'slug' => 'kitchen-dining',
                'desc' => 'Functional cookware, tableware, storage canisters, and wooden dining tools.',
                'children' => [
                    ['Serving Trays & Platters', 'serving-trays-platters', 'Handcrafted wooden serving trays, tea platters, and cheese boards.'],
                    ['Wooden Bowls & Dinnerware', 'wooden-bowls-dinnerware', 'Salad bowls, soup bowls, roti boxes, and handcrafted cutlery.'],
                    ['Spice Boxes & Masala Daanis', 'spice-boxes-masala-daanis', 'Traditional wooden masala boxes with glass lids and spoons.'],
                    ['Containers, Jars & Canisters', 'containers-jars-canisters', 'Airtight kitchen storage jars, dry fruit boxes, and combo packs.'],
                    ['Kitchen Racks & Coasters', 'kitchen-racks-coasters', 'Countertop spice racks, cup stands, and hand-painted coasters.'],
                    ['Chopping Boards & Rolling Pins', 'chopping-boards-rolling-pins', 'Heavy hardwood chakla-belan sets and butcher chopping blocks.'],
                ],
            ],
            [
                'name' => 'Home Furnishing & Textiles',
                'slug' => 'home-furnishing-textiles',
                'desc' => 'Cushions, handwoven carpets, curtains, table linen, and cotton bedding.',
                'children' => [
                    ['Cushion Covers & Throws', 'cushion-covers-throws', 'Tufted boho cushions, embroidered covers, and sofa throws.'],
                    ['Table Linen & Runners', 'table-linen-runners', 'Block-printed tablecloths, dining mats, and cotton kitchen towels.'],
                    ['Handwoven Rugs, Carpets & Mats', 'handwoven-rugs-mats', 'Braided jute rugs, cotton dhurries, and anti-slip doormats.'],
                    ['Curtains & Boho Drapes', 'curtains-boho-drapes', 'Handloom door curtains, sheer panels, and window drapes.'],
                    ['Bedsheets & Dohars', 'bedsheets-dohars', 'Jaipur block-print cotton bedsheets, quilts, and reversible dohars.'],
                ],
            ],
            [
                'name' => 'Lighting, Candles & Fragrance',
                'slug' => 'lighting-candles-fragrance',
                'desc' => 'Handcrafted lamps, terracotta diyas, scented candles, and aroma diffusers.',
                'children' => [
                    ['Diyas, T-Lights & Candle Holders', 'diyas-candle-holders', 'Brass urli bowls, clay diyas, and wooden tealight holders.'],
                    ['Decorative Lamps & Lanterns', 'decorative-lamps-lanterns', 'Bamboo pendant shades, Moroccan lanterns, and wooden table lamps.'],
                    ['Aromatherapy & Essential Oil Diffusers', 'aromatherapy-diffusers', 'Ceramic aroma burners, soy wax candles, and essential oils.'],
                    ['String & Fairy Lights', 'string-fairy-lights', 'Festive cotton-ball garlands and warm LED backdrop lights.'],
                ],
            ],
            [
                'name' => 'Pooja, Spiritual & Festive',
                'slug' => 'pooja-spiritual-festive',
                'desc' => 'Home temples, brass idols, aarti essentials, and festive Indian decor.',
                'children' => [
                    ['Wooden Home Temples (Mandir)', 'wooden-home-temples-mandir', 'Wall-mounted and floor-standing carved Sheesham pooja mandirs.'],
                    ['Brass & Craft Idols', 'brass-craft-idols', 'Ganesha, Buddha, Laxmi, and meditative spiritual sculptures.'],
                    ['Pooja Thali & Aarti Sets', 'pooja-thali-aarti-sets', 'Complete brass/copper worship thalis, bells, and panpatras.'],
                    ['Diwali Torans & Festive Decor', 'diwali-torans-festive-decor', 'Doorway bandhanwars, shubh-labh hangings, and festive combos.'],
                    ['Incense Holders & Kalash', 'incense-holders-kalash', 'Wooden agarbatti stands, dhoop burners, and copper kalash pots.'],
                ],
            ],
            [
                'name' => 'Garden & Planters',
                'slug' => 'garden-planters',
                'desc' => 'Ceramic/terracotta pots, hanging balcony planters, and wooden plant stands.',
                'children' => [
                    ['Indoor Ceramic & Terracotta Pots', 'indoor-ceramic-terracotta-pots', 'Glazed tabletop pots and painted terracotta planters.'],
                    ['Hanging & Railing Planters', 'hanging-railing-planters', 'Metal railing baskets, balcony buckets, and ceiling pot packs.'],
                    ['Multi-Tier Plant Stands & Racks', 'multi-tier-plant-stands', 'Corner pot stands, wooden ladder racks, and iron gamala shelves.'],
                    ['Tulsi & Spiritual Planters', 'tulsi-spiritual-planters', 'Traditional engraved Om & Swastik ceramic/terracotta Tulsi pots.'],
                    ['Artificial Flowers & Pebbles', 'artificial-flowers-pebbles', 'Faux botanical stems, decorative garden stones, and grass mats.'],
                ],
            ],
            [
                'name' => 'Macrame Fashion & Bags',
                'slug' => 'macrame-fashion-bags',
                'desc' => 'Hand-knotted boho bags, clutches, keychains, jewelry, and phone accessories.',
                'children' => [
                    ['Macrame Bags & Purses', 'macrame-bags-purses', 'Sling bags, totes, market bags, pouches, clutches, and bottle sleeves.'],
                    ['Macrame Accessories & Jewelry', 'macrame-accessories', 'Keychains, bag charms, bookmarks, bracelets, earrings, belts & phone straps.'],
                ],
            ],
            [
                'name' => 'Handmade Gifts',
                'slug' => 'handmade-gifts',
                'desc' => 'Curated artisan gift hampers, customized engravings, and festive combos.',
                'children' => [
                    ['Customized Products', 'customized-products', 'Made-to-order engraved and personalized decor.'],
                    ['Corporate & Bulk Gift Hampers', 'corporate-bulk-gift-hampers', 'Eco-friendly wooden desk hampers and festive client gifting sets.'],
                    ['Wedding & Housewarming Gifts', 'wedding-housewarming-gifts', 'Handcrafted return favors, trays, and new-home keepsake boxes.'],
                    ['Personalized Name Plates & Engraving', 'personalized-name-plates', 'Custom family nameplates in teak wood, resin, and cotton cord.'],
                    ['Kids & Nursery Decor', 'kids-nursery-decor', 'Handwoven baby crib mobiles and custom macrame name banners.'],
                    ['Gift Hamper Baskets & Wrap', 'gift-hamper-baskets', 'Macrame gift baskets, festive hamper ties, and woven keepsake boxes.'],
                ],
            ],
        ];

        $categoryImageMap = [
            'macrame-products' => '/images/products/macrame-4mm-main.jpg',
            'macrame-wall-hanging' => '/images/products/macrame-4mm-main.jpg',
            'macrame-jhalar' => '/images/categories/macrame-jhalar.jpg',
            'macrame-plant-hangers' => '/images/real-macrame/wp-macrame-1.jpg',
            'macrame-table-runners-coasters' => '/images/real-macrame/wall-macrame-16090.jpg',
            'macrame-shelves-organizers' => '/images/real-macrame/shelf-sisal.jpg',
            'macrame-curtain-tiebacks' => '/images/real-macrame/curtain-macrame.jpg',

            'wooden-crafts' => '/images/categories/wooden-desk-organizer.jpg',
            'wooden-home-decor' => '/images/categories/wall-decor-art.jpg',
            'wooden-furniture' => '/images/categories/wooden-furniture.jpg',
            'wooden-office-accessories' => '/images/categories/wooden-desk-organizer.jpg',
            'wooden-desk-organizers' => '/images/categories/wooden-desk-organizer.jpg',
            'laptop-stands' => '/images/categories/wooden-laptop-stand.jpg',
            'mobile-stands' => '/images/categories/wooden-mobile-stand.jpg',
            'wooden-keyholders-chowkis' => '/images/categories/customized-crafts.jpg',
            'wooden-jewelry-boxes' => '/images/categories/wooden-desk-organizer.jpg',

            'home-decor-wall-art' => '/images/real-macrame/plant-hanger-stand.jpg',
            'wall-clocks-mirrors' => '/images/real-macrame/plant-hanger-stand.jpg',
            'kitchen-dining' => '/images/categories/kitchen-dining.jpg',
            'home-furnishing-textiles' => '/images/categories/home-furnishing.jpg',
            'cushion-covers-throws' => '/images/categories/home-furnishing.jpg',
            'lighting-candles-fragrance' => '/images/categories/lighting-candles.jpg',
            'decorative-lamps-lanterns' => '/images/categories/lighting-candles.jpg',
            'pooja-spiritual-festive' => '/images/categories/pooja-spiritual.jpg',
            'garden-planters' => '/images/categories/garden-planters.jpg',
            'macrame-fashion-bags' => '/images/real-macrame/bag-handbag.jpg',
            'macrame-bags-purses' => '/images/real-macrame/bag-handbag.jpg',
            'macrame-accessories' => '/images/real-macrame/bracelet-set.jpg',
            'handmade-gifts' => '/images/categories/handmade-gifts.jpg',
            'customized-products' => '/images/categories/customized-crafts.jpg',
            'kids-nursery-decor' => '/images/real-macrame/wall-hanging-modern.jpg',
            'gift-hamper-baskets' => '/images/categories/handmade-gifts.jpg',
        ];

        $categoryModels = [];
        $sortOrder = 1;
        foreach ($categoryTree as $parentData) {
            $parentSlug = $parentData['slug'];
            $parentImage = $categoryImageMap[$parentSlug] ?? '/images/craft-placeholder.svg';
            $parent = Category::updateOrCreate(
                ['slug' => $parentSlug],
                [
                    'parent_id' => null,
                    'name' => $parentData['name'],
                    'description' => $parentData['desc'],
                    'image_path' => $parentImage,
                    'sort_order' => $sortOrder++,
                    'is_active' => true,
                ]
            );
            $categoryModels[$parentSlug] = $parent;

            foreach ($parentData['children'] as [$childName, $childSlug, $childDesc]) {
                $childImage = $categoryImageMap[$childSlug] ?? $parentImage;
                $categoryModels[$childSlug] = Category::updateOrCreate(
                    ['slug' => $childSlug],
                    [
                        'parent_id' => $parent->id,
                        'name' => $childName,
                        'description' => $childDesc,
                        'image_path' => $childImage,
                        'sort_order' => $sortOrder++,
                        'is_active' => true,
                    ]
                );
            }
        }

        // 6. Demo Customer
        $customer = User::updateOrCreate(
            ['email' => 'customer@riyanshliving.com'],
            [
                'name' => 'Aarav Sharma',
                'phone' => '9826011223',
                'password' => Hash::make('Password@123'),
                'status' => 'active',
                'address' => '22 Vijay Nagar',
                'city' => 'Indore',
                'state' => 'Madhya Pradesh',
                'pincode' => '452010',
                'email_verified_at' => $now,
                'phone_verified_at' => $now,
            ]
        );
        $customer->roles()->sync([$roleModels['customer']->id]);

        // 7. Single Official Flagship Shop: Riyansh Craft Studio (Company: RIYANSH TECH SOLUTIONS)
        $demoVendors = [
            [
                'email' => 'vendor@riyanshliving.com',
                'name' => 'Praveen Singh',
                'user_phone' => '9203861342',
                'contact_phone' => '9203861341',
                'business_name' => 'RIYANSH TECH SOLUTIONS',
                'shop_name' => 'Riyansh Craft Studio',
                'shop_slug' => 'riyansh-craft-studio',
                'tagline' => 'Home Decor • 4mm Cotton Macrame • Handcrafted Catalog',
                'plan' => 'business',
                'products' => [],
            ],
        ];

        foreach ($demoVendors as $idx => $vData) {
            $vUser = User::updateOrCreate(
                ['email' => $vData['email']],
                [
                    'name' => $vData['name'],
                    'phone' => $vData['user_phone'],
                    'password' => Hash::make('Password@123'),
                    'status' => 'active',
                    'address' => '14 Ahirkhedi, Hawabangla, Indore',
                    'city' => 'Indore',
                    'state' => 'Madhya Pradesh',
                    'pincode' => '452012',
                    'email_verified_at' => $now,
                    'phone_verified_at' => $now,
                ]
            );
            $vUser->roles()->sync([$roleModels['vendor']->id]);

            $vendorProfile = VendorProfile::updateOrCreate(
                ['user_id' => $vUser->id],
                [
                    'vendor_code' => 'RL-VND-' . str_pad((string) ($idx + 1), 4, '0', STR_PAD_LEFT),
                    'full_name' => $vData['name'],
                    'business_name' => $vData['business_name'],
                    'business_type' => 'Proprietorship',
                    'email' => $vData['email'],
                    'mobile_number' => $vData['contact_phone'],
                    'business_address' => '14 Ahirkhedi, Hawabangla, Indore',
                    'city' => 'Indore',
                    'state' => 'Madhya Pradesh',
                    'pincode' => '452012',
                    'business_logo' => '/images/riyansh-craft-studio-logo.png',
                    'approval_status' => 'approved',
                    'kyc_status' => 'verified',
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => $now,
                    'email_verified' => true,
                    'mobile_verified' => true,
                ]
            );

            $shop = Shop::updateOrCreate(
                ['vendor_profile_id' => $vendorProfile->id],
                [
                    'name' => $vData['shop_name'],
                    'slug' => $vData['shop_slug'],
                    'tagline' => $vData['tagline'],
                    'description' => "Welcome to {$vData['shop_name']} by {$vData['business_name']} — curated 4mm cotton macrame and handmade wooden crafts from Indore, India.",
                    'logo_path' => '/images/riyansh-craft-studio-logo.png',
                    'contact_email' => $vData['email'],
                    'contact_phone' => $vData['contact_phone'],
                    'address' => $vendorProfile->business_address,
                    'city' => 'Indore',
                    'state' => 'Madhya Pradesh',
                    'pincode' => '452012',
                    'status' => 'active',
                    'is_featured' => true,
                    'rating_avg' => 4.9,
                    'rating_count' => 42,
                ]
            );

            ShopSetting::updateOrCreate(
                ['shop_id' => $shop->id],
                [
                    'theme_key' => 'earthy-craft',
                    'accent_color' => '#2E4F3E',
                    'secondary_color' => '#7A4B2A',
                    'return_policy' => '7-day easy replacement for transit damage or manufacturing defects.',
                    'shipping_policy' => 'Dispatched within 48-72 hours from Indore across India.',
                    'about_story' => 'Every piece is hand-finished by skilled Indian craftspeople using sustainably sourced timber and natural cotton cords.',
                    'social_links' => ['instagram' => 'https://instagram.com/riyanshliving'],
                ]
            );

            // Remove all pre-seeded or demo products cleanly while preserving historical order references if any
            Product::withTrashed()->each(function (Product $old): void {
                if (OrderItem::where('product_id', $old->id)->exists()) {
                    if (! $old->trashed()) {
                        $old->delete();
                    }
                } else {
                    $old->forceDelete();
                }
            });
        }

        // 8. CMS Pages, Hero Banners, Announcements & FAQs
        $cmsSeed = [
            [
                'slug' => 'home-hero-primary',
                'block_type' => 'banner',
                'title' => 'Handcrafted Warmth for Mindful Homes',
                'subtitle' => 'HOME DECOR • WOODEN CRAFTS • HANDMADE',
                'content' => 'Discover independent Indian artisans crafting solid Sheesham desk organizers, ergonomic laptop stands, and hand-knotted 4mm cotton macrame wall decor.',
                'cta_label' => 'Explore Collection',
                'cta_url' => '/marketplace',
                'placement' => 'home_hero',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'top-announcement-bar',
                'block_type' => 'announcement',
                'title' => 'HOME DECOR • WOODEN CRAFTS • HANDMADE — PAN-INDIA TRACKED COURIER DELIVERY',
                'content' => 'Direct from Riyansh Craft Studio & verified Indian makers.',
                'placement' => 'top_bar',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'about-us',
                'block_type' => 'page',
                'title' => 'About RIYANSH LIVING',
                'subtitle' => 'Powered by RIYANSH TECH SOLUTIONS',
                'content' => "RIYANSH LIVING is a curated Indian multi-vendor craft marketplace connecting skilled artisans with mindful homes.\n\nOperated by RIYANSH TECH SOLUTIONS (Riyansh Craft Studio) under Praveen Singh from 14 Ahirkhedi, Hawabangla, Indore (Support: Online Help Desk at /help-desk), we empower craft studios with independent storefronts, transparent platform pricing, and pan-India commerce.",
                'meta_title' => 'About RIYANSH LIVING',
                'meta_description' => 'Learn about RIYANSH LIVING, Riyansh Craft Studio, and RIYANSH TECH SOLUTIONS in Indore.',
                'placement' => 'footer',
                'sort_order' => 1,
                'is_active' => true,
                'show_in_footer' => true,
            ],
            [
                'slug' => 'shipping-returns',
                'block_type' => 'page',
                'title' => 'Shipping & Replacement Policy',
                'subtitle' => 'Careful Eco-Safe Packaging',
                'content' => "Orders are dispatched within 48–72 hours across India via NimbusPost tracked couriers (Standard ₹60 / Express ₹120 per workshop consignment).\n\nEvery handmade wooden and 4mm cotton macrame item carries a 7-day replacement guarantee for transit damage or manufacturing defects.",
                'placement' => 'footer',
                'sort_order' => 2,
                'is_active' => true,
                'show_in_footer' => true,
            ],
            [
                'slug' => 'privacy-policy',
                'block_type' => 'page',
                'title' => 'Privacy Policy (DPDP Act, 2023 Compliant)',
                'subtitle' => 'Data Protection & User Rights',
                'content' => "RIYANSH LIVING and RIYANSH TECH SOLUTIONS process personal data strictly in compliance with India's Digital Personal Data Protection Act, 2023 (DPDP Act) and IT Security Rules.\n\n1. Purpose Limitation: We collect only essential shipping, GST invoicing, order fulfillment, and vendor KYC verification details.\n2. Payment Security: Card/UPI credentials are never stored on our servers and are tokenized securely via Razorpay.\n3. Data Principal Rights: Registered patrons and vendors may request inspection, correction, grievance redressal, or erasure via /help-desk or our Grievance Officer.",
                'meta_title' => 'Privacy Policy — DPDP Act 2023 — RIYANSH LIVING',
                'meta_description' => 'Privacy and data protection policy under India DPDP Act 2023 for RIYANSH LIVING.',
                'placement' => 'footer',
                'sort_order' => 3,
                'is_active' => true,
                'show_in_footer' => true,
            ],
            [
                'slug' => 'terms-conditions',
                'block_type' => 'page',
                'title' => 'Terms & Conditions of Use',
                'subtitle' => 'IT Act 2000 & Marketplace Terms',
                'content' => "Welcome to RIYANSH LIVING, operated by RIYANSH TECH SOLUTIONS (14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh, India).\n\n1. Seller Accountability: Independent artisans declare authentic handmade craft descriptions, Country of Origin (India), GST-inclusive MRP, and dispatch timelines.\n2. Prohibited Conduct: Automated scraping, brute-force attacks, counterfeit listings, and fraudulent orders are prohibited under the IT Act, 2000.\n3. Governing Law: Laws of India; courts at Indore, Madhya Pradesh have exclusive jurisdiction.",
                'meta_title' => 'Terms & Conditions — RIYANSH LIVING',
                'meta_description' => 'Terms of use, IT Rules 2021 compliance, and artisan charter for RIYANSH LIVING.',
                'placement' => 'footer',
                'sort_order' => 4,
                'is_active' => true,
                'show_in_footer' => true,
            ],
            [
                'slug' => 'grievance-compliance',
                'block_type' => 'page',
                'title' => 'Grievance Redressal & Consumer E-Commerce Compliance',
                'subtitle' => 'Consumer Protection (E-Commerce) Rules, 2020',
                'content' => "In compliance with India's Consumer Protection (E-Commerce) Rules, 2020 and IT (Intermediary Guidelines) Rules, 2021:\n\n• Legal Entity: RIYANSH TECH SOLUTIONS (Marketplace: RIYANSH LIVING)\n• Country of Origin & Seller Details: Displayed transparently on every product detail page.\n• Designated Grievance & Nodal Officer: Praveen Singh\n• Registered Office: 14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh, India\n• Online Grievance & Support Desk: /help-desk (Mon–Sat, 10:00 AM – 7:00 PM IST; Acknowledgement within 48 hours; resolution within 1 month).\n\nNational Consumer Helpline Escalation: Dial 1915 or visit consumerhelpline.gov.in.",
                'meta_title' => 'Grievance Redressal & Govt Compliance — RIYANSH LIVING',
                'meta_description' => 'Designated Grievance Officer and Indian E-Commerce Rules 2020 compliance disclosures.',
                'placement' => 'footer',
                'sort_order' => 5,
                'is_active' => true,
                'show_in_footer' => true,
            ],
            [
                'slug' => 'faq-macrame-care',
                'block_type' => 'faq',
                'title' => 'How do I clean a 4mm cotton macrame wall hanging?',
                'content' => 'Dust gently using a soft dry brush or lint roller. For spot cleaning, dab mildly with cool water and let air dry flat away from direct harsh sunlight.',
                'placement' => 'faq_section',
                'sort_order' => 1,
                'is_active' => true,
            ],
        ];

        foreach ($cmsSeed as $cmsData) {
            CmsBlock::updateOrCreate(['slug' => $cmsData['slug']], $cmsData);
        }

        Coupon::updateOrCreate(
            ['code' => 'RIYANSH10'],
            [
                'title' => '10% Welcome Craft Discount',
                'discount_type' => 'percentage',
                'discount_value' => 10,
                'min_order_amount' => 500,
                'max_discount_amount' => 400,
                'starts_at' => $now->copy()->subDay(),
                'expires_at' => $now->copy()->addYear(),
                'is_active' => true,
            ]
        );

        // 9. Seed Sample CRM Leads & Activities for Super Admin & Riyansh Craft Studio
        $studioVendor = VendorProfile::where('email', 'vendor@riyanshliving.com')->first();

        $seedLeads = [
            [
                'lead_code' => 'CRM-ADM-0001',
                'owner_scope' => 'admin',
                'vendor_profile_id' => null,
                'assigned_to' => $admin->id,
                'contact_name' => 'Vikramaditya Rao',
                'company_name' => 'Malwa Heritage Resorts',
                'email' => 'procurement@malwaheritage.in',
                'phone' => '9826114455',
                'city' => 'Ujjain',
                'source' => 'marketplace_inquiry',
                'stage' => 'proposal_sent',
                'priority' => 'high',
                'estimated_value' => 45000,
                'next_followup_at' => $now->copy()->addDay(),
                'notes' => 'Interested in 40 rooms bulk wooden decor & macrame wall hangings.',
            ],
            [
                'lead_code' => 'CRM-ADM-0002',
                'owner_scope' => 'admin',
                'vendor_profile_id' => null,
                'assigned_to' => $admin->id,
                'contact_name' => 'Sneha Kulkarni',
                'company_name' => 'Kulkarni Bamboo & Wood Studio',
                'email' => 'sneha@kulkarnicrafts.in',
                'phone' => '9754223311',
                'city' => 'Bhopal',
                'source' => 'vendor_onboarding',
                'stage' => 'qualified',
                'priority' => 'medium',
                'estimated_value' => 4990,
                'next_followup_at' => $now->copy()->addDays(2),
                'notes' => 'New artisan atelier onboarding inquiry for wooden & bamboo decor.',
            ],
            [
                'lead_code' => 'CRM-VND-0001',
                'owner_scope' => 'vendor',
                'vendor_profile_id' => $studioVendor?->id,
                'assigned_to' => $studioVendor?->user_id,
                'customer_user_id' => $customer->id,
                'contact_name' => 'Aarav Sharma',
                'company_name' => 'Sharma Interiors Indore',
                'email' => 'customer@riyanshliving.com',
                'phone' => '9826011223',
                'city' => 'Indore',
                'source' => 'whatsapp',
                'stage' => 'negotiation',
                'priority' => 'high',
                'estimated_value' => 18500,
                'next_followup_at' => $now->copy()->addHours(18),
                'notes' => 'Bulk order inquiry for 15 pcs 4mm Cotton Macrame Wall Organizers + Sheesham Laptop Stands.',
            ],
            [
                'lead_code' => 'CRM-VND-0002',
                'owner_scope' => 'vendor',
                'vendor_profile_id' => $studioVendor?->id,
                'assigned_to' => $studioVendor?->user_id,
                'contact_name' => 'Ritika Jain',
                'company_name' => 'Jain Corporate Gifting',
                'email' => 'ritika@jaingifts.in',
                'phone' => '9893221100',
                'city' => 'Indore',
                'source' => 'instagram',
                'stage' => 'contacted',
                'priority' => 'medium',
                'estimated_value' => 12400,
                'next_followup_at' => $now->copy()->addDays(3),
                'notes' => 'Custom engraved Wooden Desk Organizers for Diwali corporate hampers.',
            ],
        ];

        foreach ($seedLeads as $lData) {
            if ($lData['owner_scope'] === 'vendor' && ! $lData['vendor_profile_id']) {
                continue;
            }
            $lead = CrmLead::updateOrCreate(['lead_code' => $lData['lead_code']], $lData);
            if ($lead->activities()->count() === 0) {
                CrmActivity::create([
                    'crm_lead_id' => $lead->id,
                    'user_id' => $lead->assigned_to,
                    'activity_type' => 'call',
                    'summary' => 'Initial discovery call completed',
                    'outcome' => $lead->notes,
                    'completed_at' => $now,
                ]);
            }
        }
    }
}
