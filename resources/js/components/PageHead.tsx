import { Head, usePage } from '@inertiajs/react';

/** Título de la página, el mismo que envía el servidor (app/Support/Seo.php). */
export default function PageHead() {
    const { meta } = usePage<{ meta: { title: string } }>().props;

    return <Head title={meta.title} />;
}
