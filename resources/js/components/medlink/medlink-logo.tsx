import { cn } from '@/lib/utils';

type MedLinkLogoProps = {
    variant?: 'full' | 'shield';
    size?: number;
    tone?: 'ink' | 'light';
    className?: string;
};

export default function MedLinkLogo({
    variant = 'full',
    size = 40,
    tone = 'ink',
    className,
}: MedLinkLogoProps) {
    const shield = (
        <picture className="shrink-0">
            <source srcSet="/images/medlink-shield.webp" type="image/webp" />
            <img
                src="/images/medlink-shield.png"
                alt={variant === 'shield' ? 'MedLink' : ''}
                width={Math.round(size * 0.9)}
                height={size}
                style={{ height: size, width: 'auto' }}
            />
        </picture>
    );

    if (variant === 'shield') {
        return <span className={cn('inline-flex', className)}>{shield}</span>;
    }

    return (
        <span
            className={cn(
                'inline-flex items-center gap-2.5 font-display leading-none',
                tone === 'ink' ? 'text-primary' : 'text-white',
                className,
            )}
            style={{ fontSize: size * 0.62 }}
        >
            {shield}
            <span aria-label="MedLink">
                <span className="font-bold tracking-tight">Med</span>
                <span className="font-light tracking-tight">Link</span>
            </span>
        </span>
    );
}
