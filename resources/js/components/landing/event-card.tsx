import { Link } from '@inertiajs/react';
import { motion } from 'framer-motion';
import { Calendar, MapPin, Ticket } from 'lucide-react';
import { show as showEvent } from '@/routes/events';
import type { EventItem } from './data';

export default function EventCard({
    event,
    index = 0,
}: {
    event: EventItem;
    index?: number;
}) {
    return (
        <motion.article
            initial={{ opacity: 0, y: 28 }}
            whileInView={{ opacity: 1, y: 0 }}
            viewport={{ once: true, margin: '-60px' }}
            transition={{ delay: (index % 3) * 0.12, duration: 0.5 }}
            className="group flex flex-col overflow-hidden rounded-2xl bg-white shadow-md shadow-[#2D3436]/5 transition-all hover:-translate-y-1.5 hover:shadow-2xl hover:shadow-[#6C5CE7]/15"
        >
            <div className="relative h-48 overflow-hidden bg-[#6C5CE7]/10">
                {event.image ? (
                    <img
                        src={event.image}
                        alt={event.name}
                        loading="lazy"
                        className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
                    />
                ) : (
                    <div className="flex h-full w-full items-center justify-center bg-linear-to-br from-[#6C5CE7] to-[#8E7CF8]">
                        <Ticket
                            className="h-12 w-12 text-white/80"
                            aria-hidden="true"
                        />
                    </div>
                )}
                {event.category && (
                    <span className="absolute top-4 left-4 rounded-full bg-white/95 px-3 py-1 text-xs font-semibold text-[#6C5CE7] shadow-sm">
                        {event.category}
                    </span>
                )}
                <span className="absolute right-4 bottom-4 rounded-lg bg-[#2D3436]/80 px-3 py-1.5 text-sm font-bold text-white backdrop-blur-sm">
                    {event.price === 'Free' ? 'Free' : `From ${event.price}`}
                </span>
            </div>
            <div className="flex flex-1 flex-col p-6">
                <h3 className="mb-3 text-lg font-bold text-[#2D3436]">
                    <Link
                        href={showEvent(event.id)}
                        prefetch
                        className="transition-colors hover:text-[#6C5CE7]"
                    >
                        {event.name}
                    </Link>
                </h3>
                <div className="mb-5 flex-1 space-y-1.5 text-sm text-[#2D3436]/60">
                    {event.date && (
                        <p className="flex items-center gap-2">
                            <Calendar
                                className="h-4 w-4 shrink-0 text-[#6C5CE7]"
                                aria-hidden="true"
                            />
                            {event.date}
                        </p>
                    )}
                    {event.location && (
                        <p className="flex items-center gap-2">
                            <MapPin
                                className="h-4 w-4 shrink-0 text-[#6C5CE7]"
                                aria-hidden="true"
                            />
                            {event.location}
                        </p>
                    )}
                </div>
                <Link
                    href={showEvent(event.id)}
                    prefetch
                    className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#FF6B6B] px-5 py-3 text-sm font-semibold text-white shadow-lg shadow-[#FF6B6B]/25 transition-all hover:-translate-y-0.5 hover:bg-[#F35555] hover:shadow-xl hover:shadow-[#FF6B6B]/30"
                >
                    <Ticket className="h-4 w-4" aria-hidden="true" />
                    Buy Ticket
                </Link>
            </div>
        </motion.article>
    );
}
