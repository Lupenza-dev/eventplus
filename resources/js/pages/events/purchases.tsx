import { Head, Link, router } from '@inertiajs/react';
import { Clock, Receipt, Ticket, Wallet } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as eventsIndex } from '@/routes/events';
import { index as purchasesIndex } from '@/routes/events/purchases';

type Tab = 'all' | 'paid' | 'pending';

type EventSummary = {
    id: number;
    title: string;
    vendor: string | null;
    event_date: string | null;
};

type PurchaseItem = {
    id: number;
    email: string | null;
    phone_number: string | null;
    ticket_name: string;
    quantity: number;
    amount: number;
    status: string;
    payment_partner: string | null;
    checked_in: boolean;
    purchased_at: string | null;
};

type PurchasesPaginator = {
    data: PurchaseItem[];
    total: number;
    from: number | null;
    to: number | null;
    next_page_url: string | null;
    prev_page_url: string | null;
};

type Props = {
    event: EventSummary;
    status: Tab;
    counts: Record<Tab, number>;
    totals: {
        paid_amount: number;
        paid_tickets: number;
        pending_amount: number;
    };
    purchases: PurchasesPaginator;
};

const tabs: { value: Tab; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'paid', label: 'Paid' },
    { value: 'pending', label: 'Pending' },
];

const statusStyles: Record<string, string> = {
    paid: 'bg-[#00B894]/15 text-[#00B894] hover:bg-[#00B894]/15',
    pending: 'bg-[#FDCB6E]/15 text-[#B8860B] hover:bg-[#FDCB6E]/15',
    cancelled: 'bg-[#FF6B6B]/15 text-[#FF6B6B] hover:bg-[#FF6B6B]/15',
};

function formatCurrency(value: number): string {
    return value === 0 ? 'Free' : `TZS ${value.toLocaleString('en-US')}`;
}

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function StatCard({
    icon: Icon,
    label,
    value,
}: {
    icon: typeof Ticket;
    label: string;
    value: string;
}) {
    return (
        <Card className="flex-row items-center gap-4 px-4 py-4">
            <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-primary/10">
                <Icon className="h-5 w-5 text-primary" aria-hidden="true" />
            </span>
            <div className="min-w-0">
                <p className="truncate text-2xl font-semibold tracking-tight">
                    {value}
                </p>
                <p className="text-sm text-muted-foreground">{label}</p>
            </div>
        </Card>
    );
}

export default function EventPurchases({
    event,
    status,
    counts,
    totals,
    purchases,
}: Props) {
    const emptyMessages: Record<Tab, string> = {
        all: 'No one has bought tickets for this event yet.',
        paid: 'No paid purchases yet.',
        pending: 'No purchases are waiting for payment.',
    };

    return (
        <>
            <Head title={`Purchases · ${event.title}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">
                        {event.title}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Ticket purchases
                        {event.vendor ? ` · ${event.vendor}` : ''}
                        {event.event_date
                            ? ` · ${formatDate(event.event_date)}`
                            : ''}
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard
                        icon={Wallet}
                        label="Paid revenue"
                        value={formatCurrency(totals.paid_amount)}
                    />
                    <StatCard
                        icon={Ticket}
                        label="Paid tickets"
                        value={String(totals.paid_tickets)}
                    />
                    <StatCard
                        icon={Clock}
                        label="Awaiting payment"
                        value={formatCurrency(totals.pending_amount)}
                    />
                </div>

                <nav
                    aria-label="Purchase status"
                    className="flex w-full gap-1 overflow-x-auto rounded-lg bg-muted p-1 sm:w-fit"
                >
                    {tabs.map((tab) => {
                        const isActive = tab.value === status;

                        return (
                            <Link
                                key={tab.value}
                                href={purchasesIndex(event.id, {
                                    query:
                                        tab.value === 'all'
                                            ? {}
                                            : { status: tab.value },
                                })}
                                preserveScroll
                                aria-current={isActive ? 'page' : undefined}
                                className={cn(
                                    'flex flex-1 items-center justify-center gap-2 rounded-md px-4 py-1.5 text-sm font-medium whitespace-nowrap transition-colors sm:flex-none',
                                    isActive
                                        ? 'bg-background text-foreground shadow-sm'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {tab.label}
                                <span
                                    className={cn(
                                        'rounded-full px-2 py-0.5 text-xs tabular-nums',
                                        isActive
                                            ? 'bg-primary/10 text-primary'
                                            : 'bg-background/60',
                                    )}
                                >
                                    {counts[tab.value]}
                                </span>
                            </Link>
                        );
                    })}
                </nav>

                {purchases.total === 0 ? (
                    <div className="flex flex-1 flex-col items-center justify-center gap-3 rounded-xl border border-dashed p-12 text-center">
                        <span className="flex h-12 w-12 items-center justify-center rounded-full bg-primary/10">
                            <Receipt
                                className="h-6 w-6 text-primary"
                                aria-hidden="true"
                            />
                        </span>
                        <p className="font-medium">Nothing here yet</p>
                        <p className="max-w-sm text-sm text-muted-foreground">
                            {emptyMessages[status]}
                        </p>
                    </div>
                ) : (
                    <div className="flex flex-col gap-4">
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full min-w-[760px] text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/50 text-left">
                                        <th className="px-4 py-3 font-medium">
                                            Buyer
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Ticket
                                        </th>
                                        <th className="px-4 py-3 text-right font-medium">
                                            Qty
                                        </th>
                                        <th className="px-4 py-3 text-right font-medium">
                                            Amount
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Payment
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Status
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Purchased
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {purchases.data.map((purchase) => (
                                        <tr
                                            key={purchase.id}
                                            className="border-b transition-colors last:border-b-0 hover:bg-muted/30"
                                        >
                                            <td className="px-4 py-3">
                                                <div className="font-medium">
                                                    {purchase.phone_number ??
                                                        '—'}
                                                </div>
                                                {purchase.email && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {purchase.email}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                {purchase.ticket_name}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                {purchase.quantity}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                {formatCurrency(
                                                    purchase.amount,
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {purchase.payment_partner ??
                                                    '—'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap gap-1">
                                                    <Badge
                                                        variant="secondary"
                                                        className={cn(
                                                            'capitalize',
                                                            statusStyles[
                                                                purchase.status
                                                            ] ??
                                                                'text-muted-foreground',
                                                        )}
                                                    >
                                                        {purchase.status}
                                                    </Badge>
                                                    {purchase.checked_in && (
                                                        <Badge variant="outline">
                                                            Checked in
                                                        </Badge>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap text-muted-foreground">
                                                {formatDate(
                                                    purchase.purchased_at,
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
                            <p>
                                Showing{' '}
                                <span className="font-medium text-foreground">
                                    {purchases.from}–{purchases.to}
                                </span>{' '}
                                of{' '}
                                <span className="font-medium text-foreground">
                                    {purchases.total}
                                </span>{' '}
                                results
                            </p>
                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!purchases.prev_page_url}
                                    onClick={() =>
                                        purchases.prev_page_url &&
                                        router.get(
                                            purchases.prev_page_url,
                                            {},
                                            { preserveState: true },
                                        )
                                    }
                                >
                                    Previous
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!purchases.next_page_url}
                                    onClick={() =>
                                        purchases.next_page_url &&
                                        router.get(
                                            purchases.next_page_url,
                                            {},
                                            { preserveState: true },
                                        )
                                    }
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

EventPurchases.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'Events',
            href: eventsIndex(),
        },
        {
            title: 'Purchases',
            href: eventsIndex(),
        },
    ],
};
