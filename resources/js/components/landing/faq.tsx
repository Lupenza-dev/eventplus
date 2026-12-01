import { ChevronDown } from 'lucide-react';
import { faqs } from './data';
import SectionHeading from './section-heading';

export default function Faq() {
    return (
        <section id="faq" className="scroll-mt-20 bg-white py-20 lg:py-28">
            <div className="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
                <SectionHeading
                    eyebrow="FAQ"
                    title="Questions, answered"
                    description="Everything you need to know before you get your tickets."
                />
                <div className="divide-y divide-[#2D3436]/8 rounded-2xl border border-[#2D3436]/8">
                    {faqs.map((faq) => (
                        <details key={faq.question} className="group px-6 py-5">
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-4 rounded-md text-left font-semibold text-[#2D3436] marker:hidden focus-visible:ring-2 focus-visible:ring-[#6C5CE7] focus-visible:outline-none [&::-webkit-details-marker]:hidden">
                                {faq.question}
                                <ChevronDown
                                    className="h-5 w-5 shrink-0 text-[#6C5CE7] transition-transform group-open:rotate-180"
                                    aria-hidden="true"
                                />
                            </summary>
                            <p className="mt-3 text-sm leading-relaxed text-[#2D3436]/65">
                                {faq.answer}
                            </p>
                        </details>
                    ))}
                </div>
            </div>
        </section>
    );
}
