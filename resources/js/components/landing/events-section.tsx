import { Link } from '@inertiajs/react';
import { ArrowRight, Ticket } from 'lucide-react';
import { explore } from '@/routes';
import type { EventItem } from './data';
import EventCard from './event-card';
import SectionHeading from './section-heading';

export default function EventsSection({ events }: { events: EventItem[] }) {
    return (
        <section
            id="events"
            className="scroll-mt-20 bg-[#F8F9FC] py-20 lg:py-28"
        >
            <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <SectionHeading
                    eyebrow="Upcoming events"
                    title="Find your next experience"
                    description="Concerts, conferences, sports, and more — book on the site or ask the WhatsApp assistant."
                />
                {events.length === 0 ? (
                    <div className="mx-auto max-w-md rounded-2xl bg-white px-6 py-12 text-center shadow-md shadow-[#2D3436]/5">
                        <span className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#6C5CE7]/10">
                            <Ticket
                                className="h-6 w-6 text-[#6C5CE7]"
                                aria-hidden="true"
                            />
                        </span>
                        <h3 className="mt-4 text-lg font-bold text-[#2D3436]">
                            No events yet
                        </h3>
                        <p className="mt-1.5 text-sm text-[#2D3436]/60">
                            Check back soon — new events are being added every
                            day.
                        </p>
                    </div>
                ) : (
                    <>
                        <div className="grid gap-7 sm:grid-cols-2 lg:grid-cols-3">
                            {events.map((event, i) => (
                                <EventCard
                                    key={event.id}
                                    event={event}
                                    index={i}
                                />
                            ))}
                        </div>
                        <div className="mt-12 flex justify-center">
                            <Link
                                href={explore()}
                                prefetch
                                className="inline-flex items-center gap-2 rounded-xl border-2 border-[#6C5CE7] px-7 py-3 text-sm font-semibold text-[#6C5CE7] transition-all hover:-translate-y-0.5 hover:bg-[#6C5CE7] hover:text-white"
                            >
                                See all events
                                <ArrowRight
                                    className="h-4 w-4"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    </>
                )}
            </div>
        </section>
    );
}
