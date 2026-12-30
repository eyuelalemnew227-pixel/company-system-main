import ResponseDetail, { type EvaluationResponseDetail } from '@/components/evaluation/response-detail';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Evaluation History', href: '/evaluation/fill/history' },
    { title: 'View Response', href: '#' },
];

export default function EvaluationFillView({ response }: { response: EvaluationResponseDetail }) {
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;
    const [showCancelDialog, setShowCancelDialog] = useState(false);
    const [cancelling, setCancelling] = useState(false);

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    function confirmCancel() {
        if (cancelling) return;
        setCancelling(true);
        router.delete(`/evaluation/fill/history/${response.id}`, {
            onFinish: () => setCancelling(false),
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="View Evaluation" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <ResponseDetail response={response} backHref="/evaluation/fill/history" backLabel="Back to History" />
                {response.is_editable ? (
                    <div className="flex flex-wrap gap-2">
                        <Link href={`/evaluation/fill/history/${response.id}/edit`}>
                            <Button variant="outline">Edit</Button>
                        </Link>
                        <Button variant="destructive" onClick={() => setShowCancelDialog(true)}>Cancel</Button>
                    </div>
                ) : null}
            </div>

            <Dialog open={showCancelDialog} onOpenChange={(open) => { if (!cancelling) setShowCancelDialog(open); }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancel Evaluation</DialogTitle>
                        <DialogDescription>
                            This moves the submitted evaluation to Deleted Records so you can fill it again. An administrator can restore it from there.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" disabled={cancelling} onClick={() => setShowCancelDialog(false)}>Keep</Button>
                        <Button variant="destructive" disabled={cancelling} onClick={confirmCancel}>Cancel Evaluation</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
