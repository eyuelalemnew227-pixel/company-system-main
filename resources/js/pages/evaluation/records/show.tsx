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
import { usePermission } from '@/hooks/user-permissions';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Evaluation Records', href: '/evaluation/records' },
    { title: 'View Record', href: '#' },
];

export default function EvaluationRecordShow({ response }: { response: EvaluationResponseDetail }) {
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;
    const { can } = usePermission();
    const [showDeleteDialog, setShowDeleteDialog] = useState(false);
    const [deleting, setDeleting] = useState(false);

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    function confirmDelete() {
        if (deleting) return;
        setDeleting(true);
        router.delete(`/evaluation/records/${response.id}`, {
            onFinish: () => setDeleting(false),
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Evaluation Record" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <ResponseDetail response={response} backHref="/evaluation/records" backLabel="Back to Records" />
                <div className="flex flex-wrap gap-2">
                    {can('update evaluation records') ? (
                        <Link href={`/evaluation/records/${response.id}/edit`}>
                            <Button variant="outline">Edit</Button>
                        </Link>
                    ) : null}
                    {can('delete evaluation records') ? (
                        <Button variant="destructive" onClick={() => setShowDeleteDialog(true)}>Delete</Button>
                    ) : null}
                </div>
            </div>

            <Dialog open={showDeleteDialog} onOpenChange={(open) => { if (!deleting) setShowDeleteDialog(open); }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete Evaluation Record</DialogTitle>
                        <DialogDescription>
                            This deletes the evaluation record. You can restore it later from Deleted Records.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" disabled={deleting} onClick={() => setShowDeleteDialog(false)}>Keep</Button>
                        <Button variant="destructive" disabled={deleting} onClick={confirmDelete}>Delete Record</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
