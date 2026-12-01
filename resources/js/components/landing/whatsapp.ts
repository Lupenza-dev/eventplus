import { usePage } from '@inertiajs/react';

/**
 * Build a wa.me link to the EventPlus assistant with an optional pre-filled message.
 */
export function useWhatsappLink(message = 'Hi EventPlus'): string {
    const { contact } = usePage().props;

    return `https://wa.me/${contact.whatsapp_number}?text=${encodeURIComponent(message)}`;
}
