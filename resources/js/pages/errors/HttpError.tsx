import { Head } from '@inertiajs/react';

interface ErrorPageProps {
    status: number;
    title: string;
    message: string;
    action: { href: string; label: string } | null;
}

export default function HttpError({ status, title, message, action }: ErrorPageProps) {
    return (
        <main className="mis-error" lang="bn">
            <Head title={`${status} · ${title}`}>
                <meta name="robots" content="noindex, nofollow" />
                <link rel="stylesheet" href="/css/error-page.css" />
            </Head>
            <section className="mis-error-card" aria-labelledby="error-title">
                <img src="/icons/logo.png" alt="Mis Loan" width="72" height="70" />
                <p className="mis-error-code">HTTP {status}</p>
                <h1 id="error-title">{title}</h1>
                <p className="mis-error-message">{message}</p>
                <nav aria-label="পরবর্তী পদক্ষেপ">
                    {action && <a href={action.href}>{action.label}</a>}
                    <a href="/">মূল পেজে ফিরুন</a>
                </nav>
            </section>
        </main>
    );
}
