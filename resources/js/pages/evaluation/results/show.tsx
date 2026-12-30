import ResponseDetail, { type EvaluationResponseDetail } from '@/components/evaluation/response-detail';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'My Results', href: '/evaluation/results' },
    { title: 'View Result', href: '#' },
];

export default function EvaluationResultShow({ response }: { response: EvaluationResponseDetail }) {
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="My Evaluation Result" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <ResponseDetail response={response} backHref="/evaluation/results" backLabel="Back to Results" anonymous />
            </div>
        </AppLayout>
    );
}
