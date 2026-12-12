import React, { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, Calendar, Sparkles, Tag } from 'lucide-react';
import api, { formatIST } from '../api/client';
import ProductCard from '../components/ProductCard';
import { sanitizeRichHtml, stripHtmlTags } from '../components/RichTextEditor';
import { applySeoMeta } from '../utils/seo';

export default function EventDetailPage() {
    const { slug } = useParams();
    const [event, setEvent] = useState(null);
    const [products, setProducts] = useState([]);
    const [loading, setLoading] = useState(true);
    const [notFound, setNotFound] = useState(false);

    useEffect(() => {
        setLoading(true);
        setNotFound(false);
        api.get(`/marketplace/events/${slug}`)
            .then(({ data }) => {
                setEvent(data.event);
                setProducts(data.products?.data || []);
                if (data.event) {
                    applySeoMeta({
                        title: `${data.event.title} (${data.event.discount_percent}% Off) — RIYANSH LIVING`,
                        description: stripHtmlTags(data.event.description || `${data.event.title} handmade artisan sale event`),
                        keywords: `${data.event.title}, handmade craft sale, Indian decor event, Riyansh Living`,
                        image: `/og/render.png?type=event&slug=${encodeURIComponent(slug)}`,
                        canonicalPath: `/events/${slug}`,
                    });
                }
            })
            .catch(() => setNotFound(true))
            .finally(() => setLoading(false));
    }, [slug]);

    if (loading) {
        return <div className="max-w-[1440px] mx-auto px-4 py-16 text-center text-sm text-[#424844]">Loading event celebration details...</div>;
    }

    if (notFound || !event) {
        return (
            <div className="max-w-xl mx-auto px-4 py-20 text-center space-y-4">
                <div className="artisanal-card rounded-2xl p-10 space-y-4">
                    <h1 className="font-serif text-3xl font-semibold text-[#1B1C1C]">Event Not Active</h1>
                    <p className="text-sm text-[#424844]">This sale celebration has ended or is currently unavailable.</p>
                    <Link to="/marketplace" className="inline-block rounded bg-[#10271D] text-white px-6 py-2.5 text-xs font-semibold uppercase tracking-wider">
                        Explore All Crafts →
                    </Link>
                </div>
            </div>
        );
    }

    return (
        <div className="bg-[#FCF9F8] pb-16">
            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 pt-8 pb-6">
                <Link to="/marketplace" className="inline-flex items-center gap-1.5 text-xs font-semibold text-[#765438] hover:text-[#10271D] mb-4">
                    <ArrowLeft className="w-3.5 h-3.5" /> Back to Marketplace
                </Link>

                <div className="artisanal-card rounded-2xl overflow-hidden bg-white border border-[#E9DFD0]">
                    {(event.banner_image || event.poster_image) && (
                        <div className="relative h-60 sm:h-80 lg:h-96 bg-[#F6F3F2] overflow-hidden">
                            <img src={event.banner_image || event.poster_image} alt={event.title} className="w-full h-full object-cover" />
                            <div className="absolute inset-0 bg-gradient-to-t from-black/75 via-black/20 to-transparent" />
                            <div className="absolute bottom-5 left-5 right-5 flex flex-wrap items-end justify-between gap-4 text-white">
                                <div className="flex items-end gap-4">
                                    {event.poster_image && event.banner_image && (
                                        <img
                                            src={event.poster_image}
                                            alt={`${event.title} Poster`}
                                            className="hidden sm:block w-28 h-36 rounded-xl object-cover border-2 border-white shadow-lg shrink-0"
                                        />
                                    )}
                                    <div>
                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-[#765438] px-3.5 py-1 text-[11px] font-bold uppercase tracking-wider shadow">
                                            <Sparkles className="w-3.5 h-3.5" />
                                            {event.badge_label || 'Festival Celebration'} • {event.discount_percent}% Off
                                        </span>
                                        <h1 className="font-serif text-3xl sm:text-5xl font-bold mt-2 drop-shadow-sm">{event.title}</h1>
                                    </div>
                                </div>
                                <div className="rounded-xl bg-white/95 text-[#10271D] px-4 py-2.5 text-xs font-bold shadow">
                                    Flat {event.discount_percent}% Extra Event Off
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="p-6 sm:p-8 space-y-4">
                        {!event.banner_image && !event.poster_image && (
                            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#F0EDED] pb-4">
                                <div>
                                    <span className="inline-flex items-center gap-1.5 rounded-full bg-[#FFDCC2] text-[#765438] px-3 py-1 text-[11px] font-bold uppercase tracking-wider">
                                        <Tag className="w-3.5 h-3.5" /> {event.badge_label || 'Sale Event'} • {event.discount_percent}% Off
                                    </span>
                                    <h1 className="font-serif text-3xl sm:text-4xl font-bold text-[#1B1C1C] mt-2">{event.title}</h1>
                                </div>
                                <div className="rounded-xl bg-[#10271D] text-white px-4 py-2 text-xs font-bold">
                                    Flat {event.discount_percent}% Off on Participating Crafts
                                </div>
                            </div>
                        )}

                        {event.description && (
                            <div
                                className="text-sm text-[#424844] leading-relaxed max-w-4xl [&_ul]:list-disc [&_ol]:list-decimal [&_ul]:pl-5 [&_ol]:pl-5 [&_h2]:font-serif [&_h2]:text-lg [&_h2]:font-semibold [&_h2]:mt-3"
                                dangerouslySetInnerHTML={{ __html: sanitizeRichHtml(event.description) }}
                            />
                        )}

                        <div className="flex flex-wrap items-center gap-4 text-xs text-[#765438] font-medium pt-2">
                            <span className="inline-flex items-center gap-1.5">
                                <Sparkles className="w-3.5 h-3.5" /> {products.length} Handcrafted Product(s) Featured
                            </span>
                            {event.ends_at && (
                                <span className="inline-flex items-center gap-1.5">
                                    <Calendar className="w-3.5 h-3.5" /> Ends: {formatIST(event.ends_at)}
                                </span>
                            )}
                        </div>
                    </div>
                </div>
            </section>

            <section className="max-w-[1440px] mx-auto px-4 lg:px-10 pt-4">
                {products.length === 0 ? (
                    <div className="artisanal-card rounded-2xl p-12 text-center space-y-3 bg-white">
                        <p className="font-serif text-2xl font-medium text-[#1B1C1C]">Artisans are adding creations to this celebration</p>
                        <p className="text-xs text-[#424844]">Check back soon for participating wooden &amp; macrame works, or browse our main catalog.</p>
                        <Link to="/marketplace" className="inline-block rounded bg-[#10271D] text-white px-6 py-2.5 text-xs font-semibold">
                            Browse Main Catalog →
                        </Link>
                    </div>
                ) : (
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                        {products.map((product) => (
                            <ProductCard key={product.id} product={product} />
                        ))}
                    </div>
                )}
            </section>
        </div>
    );
}
