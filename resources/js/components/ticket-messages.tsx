import { formatDateTime } from '@/lib/format';
import type { TradingTicketMessage } from '@/types';

export function TicketMessages({
    messages,
}: {
    messages: TradingTicketMessage[];
}) {
    return messages.map((message) => (
        <div key={message.id} className="border-l-2 pl-3 text-sm">
            <p className="text-muted-foreground">
                {message.sender_name ?? message.sender_type} ·{' '}
                {formatDateTime(message.remote_created_at)}
            </p>
            <p className="whitespace-pre-wrap">{message.message}</p>
            {message.attachment_url && (
                <a
                    href={message.attachment_url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="underline underline-offset-4"
                >
                    {message.attachment_name ?? 'Attachment'}
                </a>
            )}
        </div>
    ));
}
