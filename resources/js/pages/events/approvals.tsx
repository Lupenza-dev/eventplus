import { Form, Head } from '@inertiajs/react';
import {
    Building2,
    CalendarDays,
    Check,
    ClipboardCheck,
    MapPin,
    Ticket,
    UserRound,
    X,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes';
import {
    approve,
    index as approvalsIndex,
    reject,
} from '@/routes/event-approvals';

type PendingEvent = {
    id: number;
    title: string;
    description: string | null;
    location: string | null;
    event_date: string | null;
    start_date: string | null;
    end_date: string | null;
    is_paid_event: boolean;
    image_url: string | null;
    category: string | null;
    vendor: string | null;
    created_by: string | null;
    tickets_count: number;
    submitted_at: string | null;
};

type Props = {
    events: PendingEvent[];
};

type Decision = 'approve' | 'reject';

function formatDateTime(value: string | null): string {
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

function eventSchedule(event: PendingEvent): string {
    if (event.event_date) {
        return formatDateTime(event.event_date);
    }

    return `${formatDateTime(event.start_date)} – ${formatDateTime(event.end_date)}`;
}

function ReviewDialog({
    event,
    decision,
}: {
    event: PendingEvent;
    decision: Decision;
}) {
    const [open, setOpen] = useState(false);
    const isApprove = decision === 'approve';
    const route = isApprove ? approve : reject;
    const fieldId = `${decision}-remarks-${event.id}`;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                {isApprove ? (
                    <Button
                        size="sm"
                        className="bg-[#00B894] text-white hover:bg-[#00B894]/90"
                    >
                        <Check className="h-4 w-4" aria-hidden="true" />
                        Approve
                    </Button>
                ) : (
                    <Button
                        size="sm"
                        variant="outline"
                        className="text-destructive hover:text-destructive"
                    >
                        <X className="h-4 w-4" aria-hidden="true" />
                        Reject
                    </Button>
                )}
            </DialogTrigger>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {isApprove ? 'Approve event' : 'Reject event'}
                    </DialogTitle>
                    <DialogDescription>
                        {isApprove ? 'Approve ' : 'Reject '}
                        <span className="font-semibold text-foreground">
                            {event.title}
                        </span>
                        {isApprove
                            ? '? It will become visible to buyers.'
                            : '? Tell the vendor what needs to change.'}
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...route.form(event.id)}
                    onSuccess={() => setOpen(false)}
                    className="flex flex-col gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor={fieldId}>
                                    Remarks{isApprove ? ' (optional)' : ''}
                                </Label>
                                <Textarea
                                    id={fieldId}
                                    name="remarks"
                                    rows={4}
                                    required={!isApprove}
                                    maxLength={1000}
                                    placeholder={
                                        isApprove
                                            ? 'Any note for the vendor'
                                            : 'Reason for rejecting this event'
                                    }
                                />
                                <InputError message={errors.remarks} />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    variant={
                                        isApprove ? 'default' : 'destructive'
                                    }
                                    disabled={processing}
                                >
                                    {processing && <Spinner />}
                                    {isApprove ? 'Approve' : 'Reject'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function PendingEventCard({ event }: { event: PendingEvent }) {
    return (
        <Card className="overflow-hidden py-0">
            <CardContent className="flex flex-col gap-4 p-4 sm:flex-row">
                {event.image_url ? (
                    <img
                        src={event.image_url}
                        alt={event.title}
                        className="h-40 w-full shrink-0 rounded-lg border object-cover sm:h-32 sm:w-48"
                    />
                ) : (
                    <span className="flex h-32 w-full shrink-0 items-center justify-center rounded-lg bg-primary/10 sm:w-48">
                        <CalendarDays
                            className="h-8 w-8 text-primary"
                            aria-hidden="true"
                        />
                    </span>
                )}

                <div className="flex min-w-0 flex-1 flex-col gap-3">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0">
                            <h2 className="font-semibold">{event.title}</h2>
                            <div className="mt-1 flex flex-wrap gap-2">
                                {event.category && (
                                    <Badge variant="secondary">
                                        {event.category}
                                    </Badge>
                                )}
                                <Badge variant="outline">
                                    {event.is_paid_event
                                        ? 'Paid event'
                                        : 'Free event'}
                                </Badge>
                            </div>
                        </div>
                        <div className="flex gap-2">
                            <ReviewDialog event={event} decision="reject" />
                            <ReviewDialog event={event} decision="approve" />
                        </div>
                    </div>

                    <dl className="grid gap-2 text-sm text-muted-foreground sm:grid-cols-2">
                        <div className="flex items-center gap-2">
                            <Building2
                                className="h-4 w-4 shrink-0"
                                aria-hidden="true"
                            />
                            <dt className="sr-only">Vendor</dt>
                            <dd className="truncate">
                                {event.vendor ?? 'No vendor'}
                            </dd>
                        </div>
                        <div className="flex items-center gap-2">
                            <CalendarDays
                                className="h-4 w-4 shrink-0"
                                aria-hidden="true"
                            />
                            <dt className="sr-only">Date</dt>
                            <dd className="truncate">{eventSchedule(event)}</dd>
                        </div>
                        <div className="flex items-center gap-2">
                            <MapPin
                                className="h-4 w-4 shrink-0"
                                aria-hidden="true"
                            />
                            <dt className="sr-only">Location</dt>
                            <dd className="truncate">
                                {event.location ?? '—'}
                            </dd>
                        </div>
                        <div className="flex items-center gap-2">
                            <Ticket
                                className="h-4 w-4 shrink-0"
                                aria-hidden="true"
                            />
                            <dt className="sr-only">Ticket types</dt>
                            <dd>
                                {event.tickets_count} ticket type
                                {event.tickets_count === 1 ? '' : 's'}
                            </dd>
                        </div>
                        <div className="flex items-center gap-2 sm:col-span-2">
                            <UserRound
                                className="h-4 w-4 shrink-0"
                                aria-hidden="true"
                            />
                            <dt className="sr-only">Submitted</dt>
                            <dd className="truncate">
                                Submitted by {event.created_by ?? 'unknown'} on{' '}
                                {formatDateTime(event.submitted_at)}
                            </dd>
                        </div>
                    </dl>

                    {event.description && (
                        <p className="line-clamp-3 text-sm">
                            {event.description}
                        </p>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}

export default function EventApprovals({ events }: Props) {
    return (
        <>
            <Head title="Event Approvals" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">
                        Event Approvals
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Review new events before they are published. Oldest
                        submissions first.
                    </p>
                </div>

                {events.length === 0 ? (
                    <div className="flex flex-1 flex-col items-center justify-center gap-3 rounded-xl border border-dashed p-12 text-center">
                        <span className="flex h-12 w-12 items-center justify-center rounded-full bg-primary/10">
                            <ClipboardCheck
                                className="h-6 w-6 text-primary"
                                aria-hidden="true"
                            />
                        </span>
                        <p className="font-medium">All caught up</p>
                        <p className="max-w-sm text-sm text-muted-foreground">
                            There are no events waiting for approval.
                        </p>
                    </div>
                ) : (
                    <div className="flex flex-col gap-4">
                        {events.map((event) => (
                            <PendingEventCard key={event.id} event={event} />
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

EventApprovals.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'Event Approvals',
            href: approvalsIndex(),
        },
    ],
};
