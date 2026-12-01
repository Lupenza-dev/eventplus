import { Head, Link, router } from '@inertiajs/react';
import { MotionConfig } from 'framer-motion';
import { MessageCircle, Search, Ticket, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import type { EventItem } from '@/components/landing/data';
import EventCard from '@/components/landing/event-card';
import Footer from '@/components/landing/footer';
import Navbar from '@/components/landing/navbar';
import { useWhatsappLink } from '@/components/landing/whatsapp';
import { cn } from '@/lib/utils';
import { explore } from '@/routes';

type Category = {
    id: number;
    name: string;
};

type EventsPaginator = {
    data: EventItem[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    next_page_url: string | null;
    prev_page_url: string | null;
};

type Props = {
    events: EventsPaginator;
    categories: Category[];
    filters: {
        search: string;
        category: number | null;
    };
};

export default function ExploreEvents({ events, categories, filters }: Props) {
    const [search, setSearch] = useState(filters.search);
    const whatsappUrl = useWhatsappLink(
        filters.search
            ? `Hi EventPlus, I'm looking for "${filters.search}" events`
            : 'Hi EventPlus, help me find an event',
    );

    function visit(query: { search?: string; category?: number | null }) {
        const params: Record<string, string> = {};
        const nextSearch = (query.search ?? filters.search).trim();
        const nextCategory =
            'category' in query ? query.category : filters.category;

        if (nextSearch) {
            params.search = nextSearch;
        }

        if (nextCategory) {
            params.category = String(nextCategory);
        }

        router.get(explore.url(), params, {
            preserveState: true,
            preserveScroll: true,
            only: ['events', 'filters'],
        });
    }

    function submitSearch(event: FormEvent) {
        event.preventDefault();
        visit({ search });
    }

    function clearSearch() {
        setSearch('');
        visit({ search: '' });
    }

    const chipClass = (active: boolean) =>
        cn(
            'rounded-full border px-4 py-1.5 text-sm font-medium whitespace-nowrap transition-colors',
            active
                ? 'border-[#6C5CE7] bg-[#6C5CE7] text-white'
                : 'border-[#2D3436]/10 bg-white text-[#2D3436]/70 hover:border-[#6C5CE7]/40 hover:text-[#6C5CE7]',
        );

    return (
        <MotionConfig reducedMotion="user">
            <Head title="All events — EventPlus" />
            <div className="bg-white font-sans text-[#2D3436] antialiased">
                <Navbar />
                <main className="bg-[#F8F9FC]">
                    <section className="border-b border-[#2D3436]/5 bg-white">
                        <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                            <h1 className="text-3xl font-extrabold tracking-tight sm:text-4xl">
                                All events
                            </h1>
                            <p className="mt-2 text-[#2D3436]/60">
                                Every upcoming event on EventPlus, soonest
                                first.
                            </p>

                            <form
                                onSubmit={submitSearch}
                                role="search"
                                className="mt-6 flex max-w-2xl gap-2"
                            >
                                <div className="relative flex-1">
                                    <Search
                                        className="pointer-events-none absolute top-1/2 left-4 h-4 w-4 -translate-y-1/2 text-[#2D3436]/40"
                                        aria-hidden="true"
                                    />
                                    <label
                                        htmlFor="event-search"
                                        className="sr-only"
                                    >
                                        Search events
                                    </label>
                                    <input
                                        id="event-search"
                                        type="search"
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                        placeholder="Search by event name or location"
                                        maxLength={100}
                                        className="h-12 w-full rounded-xl border border-[#2D3436]/10 bg-[#F8F9FC] pr-10 pl-11 text-sm transition-colors outline-none placeholder:text-[#2D3436]/40 focus:border-[#6C5CE7] focus:bg-white focus:ring-2 focus:ring-[#6C5CE7]/20"
                                    />
                                    {filters.search && (
                                        <button
                                            type="button"
                                            onClick={clearSearch}
                                            aria-label="Clear search"
                                            className="absolute top-1/2 right-3 -translate-y-1/2 rounded-md p-1 text-[#2D3436]/40 hover:text-[#2D3436]"
                                        >
                                            <X
                                                className="h-4 w-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    )}
                                </div>
                                <button
                                    type="submit"
                                    className="h-12 rounded-xl bg-[#6C5CE7] px-6 text-sm font-semibold text-white shadow-lg shadow-[#6C5CE7]/25 transition-colors hover:bg-[#5B4BD4]"
                                >
                                    Search
                                </button>
                            </form>

                            {categories.length > 0 && (
                                <div
                                    className="-mx-4 mt-5 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0"
                                    aria-label="Filter by category"
                                >
                                    <button
                                        type="button"
                                        onClick={() =>
                                            visit({ category: null })
                                        }
                                        aria-pressed={!filters.category}
                                        className={chipClass(!filters.category)}
                                    >
                                        All
                                    </button>
                                    {categories.map((category) => (
                                        <button
                                            key={category.id}
                                            type="button"
                                            onClick={() =>
                                                visit({ category: category.id })
                                            }
                                            aria-pressed={
                                                filters.category === category.id
                                            }
                                            className={chipClass(
                                                filters.category ===
                                                    category.id,
                                            )}
                                        >
                                            {category.name}
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>
                    </section>

                    <section className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                        {events.total === 0 ? (
                            <div className="mx-auto max-w-md rounded-2xl bg-white px-6 py-12 text-center shadow-md shadow-[#2D3436]/5">
                                <span className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#6C5CE7]/10">
                                    <Ticket
                                        className="h-6 w-6 text-[#6C5CE7]"
                                        aria-hidden="true"
                                    />
                                </span>
                                <h2 className="mt-4 text-lg font-bold">
                                    No events found
                                </h2>
                                <p className="mt-1.5 text-sm text-[#2D3436]/60">
                                    Try another search or category, or ask our
                                    WhatsApp assistant to help you find
                                    something.
                                </p>
                                <a
                                    href={whatsappUrl}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="mt-5 inline-flex items-center gap-2 rounded-xl bg-[#00B894] px-5 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-[#00A383]"
                                >
                                    <MessageCircle
                                        className="h-4 w-4"
                                        aria-hidden="true"
                                    />
                                    Ask on WhatsApp
                                </a>
                            </div>
                        ) : (
                            <>
                                <p className="mb-6 text-sm text-[#2D3436]/60">
                                    {events.total} event
                                    {events.total === 1 ? '' : 's'}
                                </p>
                                <div className="grid gap-7 sm:grid-cols-2 lg:grid-cols-3">
                                    {events.data.map((event, i) => (
                                        <EventCard
                                            key={event.id}
                                            event={event}
                                            index={i}
                                        />
                                    ))}
                                </div>

                                {events.last_page > 1 && (
                                    <nav
                                        aria-label="Pagination"
                                        className="mt-12 flex items-center justify-center gap-3 text-sm"
                                    >
                                        {events.prev_page_url ? (
                                            <Link
                                                href={events.prev_page_url}
                                                preserveScroll={false}
                                                className="rounded-xl border border-[#2D3436]/10 bg-white px-5 py-2.5 font-semibold transition-colors hover:border-[#6C5CE7] hover:text-[#6C5CE7]"
                                            >
                                                Previous
                                            </Link>
                                        ) : (
                                            <span className="rounded-xl border border-[#2D3436]/5 px-5 py-2.5 font-semibold text-[#2D3436]/30">
                                                Previous
                                            </span>
                                        )}
                                        <span className="text-[#2D3436]/60">
                                            Page {events.current_page} of{' '}
                                            {events.last_page}
                                        </span>
                                        {events.next_page_url ? (
                                            <Link
                                                href={events.next_page_url}
                                                preserveScroll={false}
                                                className="rounded-xl border border-[#2D3436]/10 bg-white px-5 py-2.5 font-semibold transition-colors hover:border-[#6C5CE7] hover:text-[#6C5CE7]"
                                            >
                                                Next
                                            </Link>
                                        ) : (
                                            <span className="rounded-xl border border-[#2D3436]/5 px-5 py-2.5 font-semibold text-[#2D3436]/30">
                                                Next
                                            </span>
                                        )}
                                    </nav>
                                )}
                            </>
                        )}
                    </section>
                </main>
                <Footer />
            </div>
        </MotionConfig>
    );
}
