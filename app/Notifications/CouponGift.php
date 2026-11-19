<?php

namespace App\Notifications;

use App\Models\Coupon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Un código personal enviado por el superadmin (docs/ESPECIFICACION.md
 * §3.5, tarea 1.27): su mensaje (por ejemplo, una disculpa), si tiene, y
 * después el código con las instrucciones, que salen de las reglas del
 * cupón para que nunca las contradigan. Le llega al correo del cupón, tenga
 * cuenta o no.
 */
class CouponGift extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly Coupon $coupon) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $coupon = $this->coupon->loadMissing('event');
        $mail = (new MailMessage)->subject(__('A coupon for your next purchase at PhotoSpeed'));

        // Un párrafo por cada bloque separado por una línea en blanco. Sin
        // enlaces ni imágenes: el correo es Markdown y el texto es plano.
        foreach (preg_split('/\R{2,}/', (string) $coupon->renderedMessage(), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $paragraph) {
            $mail->line(self::plain(trim($paragraph)));
        }

        $mail->line(__('Your code is **:code**: :discount off the total of your cart.', [
            'code' => $coupon->code,
            'discount' => $coupon->discountLabel(),
        ]));

        // Una sola lista con las instrucciones.
        $mail->line(implode("\n", array_map(fn (string $rule): string => '- '.$rule, $this->rules($coupon))));

        return $mail->action(
            __('Find my photos'),
            $coupon->event === null ? route('home') : route('events.show', $coupon->event),
        );
    }

    /**
     * Texto que va en el Markdown del correo sin volverse un enlace o una
     * imagen: el nombre del evento lo escribe el organizador.
     */
    private static function plain(string $text): string
    {
        return addcslashes($text, '[]');
    }

    /**
     * Las instrucciones de uso, con las reglas del cupón.
     *
     * @return list<string>
     */
    private function rules(Coupon $coupon): array
    {
        $format = 'j \d\e F \d\e Y, g:i a';

        return array_values(array_filter([
            $coupon->event === null
                ? __('It works in any event.')
                : __('It works in :event.', ['event' => self::plain($coupon->event->name)]),
            $coupon->starts_at?->isFuture()
                ? __('You can use it from :date.', ['date' => $coupon->starts_at->translatedFormat($format)])
                : null,
            $coupon->ends_at === null
                ? null
                : __('It expires on :date (Colombia time).', ['date' => $coupon->ends_at->translatedFormat($format)]),
            trans_choice('You can use it once.|You can use it :count times.', $coupon->max_uses_per_buyer),
            __('It only works if you buy with this email.'),
            __('When you pay, write it in «Do you have a code?».'),
        ]));
    }
}
