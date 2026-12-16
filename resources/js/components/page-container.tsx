import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

type Props = ComponentProps<'div'> & {
    /** `narrow` suits a single record's page; `default` suits lists. */
    size?: 'default' | 'narrow';
};

/** Centres an app page's content with side margins that grow with the screen. */
export function PageContainer({
    size = 'default',
    className,
    ...props
}: Props) {
    return (
        <div
            className={cn(
                'mx-auto flex w-full flex-col gap-6 px-4 py-4 sm:px-6 lg:px-8 lg:py-6',
                size === 'narrow' ? 'max-w-5xl' : 'max-w-7xl',
                className,
            )}
            {...props}
        />
    );
}
