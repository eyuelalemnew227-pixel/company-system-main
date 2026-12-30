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
import { Head, router, usePage } from '@inertiajs/react';
import { CheckCircle, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Rejected Evaluations', href: '/evaluation/rejected' },
    { title: 'View Rejected Evaluation', href: '#' },
];

export default function EvaluationRejectedShow({ response }: { response: EvaluationResponseDetail }) {
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;
    const [showForceAcceptDialog, setShowForceAcceptDialog] = useState(false);
    const [showCancelDialog, setShowCancelDialog] = useState(false);

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rejected Evaluation" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <ResponseDetail response={response} backHref="/evaluation/rejected" backLabel="Back to Rejected" />
                <div className="flex flex-wrap gap-2">
                    <Button className="bg-green-600 hover:bg-green-700" onClick={() => setShowForceAcceptDialog(true)}>
                        <CheckCircle className="mr-2 h-4 w-4" />
                        Force Accept
                    </Button>
                    <Button variant="destructive" onClick={() => setShowCancelDialog(true)}>
                        <Trash2 className="mr-2 h-4 w-4" />
                        Cancel
                    </Button>
                </div>
            </div>

            <Dialog open={showForceAcceptDialog} onOpenChange={setShowForceAcceptDialog}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Force Accept Rejected Evaluation</DialogTitle>
                        <DialogDescription>
                            This keeps the scores and marks the evaluation as accepted.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setShowForceAcceptDialog(false)}>Cancel</Button>
                        <Button
                            className="bg-green-600 hover:bg-green-700"
                            onClick={() => router.post(`/evaluation/rejected/${response.id}/approve`)}
                        >
                            Force Accept
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={showCancelDialog} onOpenChange={setShowCancelDialog}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancel Evaluation</DialogTitle>
                        <DialogDescription>
                            This permanently deletes the rejected evaluation so the evaluator can fill it again.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setShowCancelDialog(false)}>Keep</Button>
                        <Button variant="destructive" onClick={() => router.delete(`/evaluation/rejected/${response.id}`)}>
                            Delete Permanently
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
