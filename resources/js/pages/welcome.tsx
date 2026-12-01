import { Head } from '@inertiajs/react';
import { MotionConfig } from 'framer-motion';
import type { EventItem } from '@/components/landing/data';
import EventsSection from '@/components/landing/events-section';
import Faq from '@/components/landing/faq';
import Footer from '@/components/landing/footer';
import Hero from '@/components/landing/hero';
import HowItWorks from '@/components/landing/how-it-works';
import Navbar from '@/components/landing/navbar';
import Testimonials from '@/components/landing/testimonials';
import WhyChoose from '@/components/landing/why-choose';

export default function Welcome({
    events,
    whatsappQr,
}: {
    events: EventItem[];
    whatsappQr: string;
}) {
    return (
        <MotionConfig reducedMotion="user">
            <Head title="EventPlus — Discover Events and Buy Tickets Through WhatsApp" />
            <div className="scroll-smooth bg-white font-sans text-[#2D3436] antialiased">
                <Navbar />
                <main>
                    <Hero whatsappQr={whatsappQr} />
                    <EventsSection events={events} />
                    <HowItWorks />
                    <WhyChoose />
                    <Testimonials />
                    <Faq />
                </main>
                <Footer />
            </div>
        </MotionConfig>
    );
}
