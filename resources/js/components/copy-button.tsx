import { Check, Copy } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';

type Props = {
    text: string;
    /** What is copied, for a row's icon-only button. Without it the button shows its own words. */
    label?: string;
    /** The button's own words before it is pressed, when "Copy" does not say enough. */
    words?: string;
};

export function CopyButton({ text, label, words = 'Copy' }: Props) {
    const [copiedText, copy] = useClipboard();
    const copied = copiedText === text;
    const Icon = copied ? Check : Copy;
    const currentWords = copied ? 'Copied' : words;

    async function copyText(): Promise<void> {
        if (!(await copy(text))) {
            toast.error(
                'Your browser blocked copying. Allow it and try again.',
            );
        }
    }

    return (
        <Button
            type="button"
            variant={label ? 'ghost' : 'outline'}
            size={label ? 'icon' : 'default'}
            title={label && `${currentWords} ${label}`}
            aria-label={label && `${currentWords} ${label}`}
            onClick={() => void copyText()}
        >
            <Icon aria-hidden="true" />
            {!label && currentWords}
        </Button>
    );
}
