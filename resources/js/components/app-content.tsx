import { SidebarInset } from '@/components/ui/sidebar';
import * as React from 'react';

interface AppContentProps extends React.ComponentProps<'div'> {
    variant?: 'header' | 'sidebar';
}

export function AppContent({ variant = 'header', children, ...props }: AppContentProps) {
    if (variant === 'sidebar') {
        return <SidebarInset className="min-w-0 max-w-full overflow-x-clip" {...props}>{children}</SidebarInset>;
    }

    return (
        <main className="flex h-full w-full max-w-full min-w-0 flex-1 flex-col gap-4 overflow-x-clip" {...props}>
            {children}
        </main>
    );
}
