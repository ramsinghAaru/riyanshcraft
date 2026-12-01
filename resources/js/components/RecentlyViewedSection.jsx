import React from 'react';
import { Link } from 'react-router-dom';
import { formatINR } from '../api/client';
import { getRecentlyViewed } from '../utils/storefrontStorage';

export default function RecentlyViewedSection({ excludeProductId = null, title = 'Recently Viewed Crafts' }) {
    const items = getRecentlyViewed(excludeProductId).slice(0, 4);
    if (items.length === 0) return null;

    return (
        <section className="max-w-[1440px] mx-auto px-4 lg:px-10 py-8 space-y-5">
            <div className="flex items-end justify-between border-b border-[#E9DFD0] pb-3">
                <div>
                    <div className="text-[11px] font-semibold uppercase tracking-[0.14em] text-[#765438]">
                        Your Craft Trail
                    </div>
                    <h2 className="font-serif text-2xl sm:text-3xl font-semibold text-[#1B1C1C]">
                        {title}
                    </h2>
                </div>
                <Link to="/marketplace" className="text-xs font-semibold text-[#10271D] underline underline-offset-4">
                    Explore More Crafts →
                </Link>
            </div>

            <div className="grid grid-cols-2 md:grid-cols-4 gap-4 sm:gap-6">
                {items.map((item) => (
                    <Link
                        key={item.id}
                        to={`/products/${item.slug}`}
                        className="group artisanal-card rounded-xl overflow-hidden flex flex-col hover:border-[#765438] transition"
                    >
                        <div className="aspect-square bg-[#F6F3F2] overflow-hidden">
                            <img
                                src={item.image_path || '/images/craft-placeholder.svg'}
                                alt={item.name}
                                className="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                            />
                        </div>
                        <div className="p-3.5 space-y-1">
                            {item.shop_name && (
                                <div className="text-[10px] uppercase tracking-wider text-[#765438] font-semibold truncate">
                                    {item.shop_name}
                                </div>
                            )}
                            <div className="font-serif font-medium text-sm text-[#1B1C1C] line-clamp-2">{item.name}</div>
                            <div className="text-sm font-bold text-[#10271D]">{formatINR(item.price)}</div>
                        </div>
                    </Link>
                ))}
            </div>
        </section>
    );
}
