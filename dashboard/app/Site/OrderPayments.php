<?php

namespace App\Site;

use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/* A confirmed order of the website is also a payment here, one for each course. So the student finds it under
   "Transaction", and the admin in Payments, Revenue and Reports. The table site_order_payments has which payment is
   for which order, so nothing is counted twice.

   All money belongs to the institute: the teacher gets no share of it, whatever "Revenue Settings" says.

   $order comes from the website (describePayment in server/src/utils/dashboard.js):
   { number, total, items: [{ courseId, price }], payment: { method, transactionId, paymentId, trxId, mode, paidAt }, updatedAt } */
class OrderPayments
{
    /* For validate(). $name is the field with the order */
    public static function rules(string $name): array
    {
        return [
            "$name.number" => "required_with:$name|string|max:20",
            "$name.total" => "required_with:$name|numeric|min:0",
            "$name.items" => "required_with:$name|array|max:100",
            "$name.items.*.courseId" => 'required|integer',
            "$name.items.*.price" => 'required|numeric|min:0',
            "$name.payment.method" => 'nullable|string|max:20',
            "$name.payment.transactionId" => 'nullable|string|max:100',
            "$name.payment.paymentId" => 'nullable|string|max:100',
            "$name.payment.trxId" => 'nullable|string|max:100',
            "$name.payment.mode" => 'nullable|in:sandbox,live',
            "$name.payment.paidAt" => 'nullable|date',
            "$name.updatedAt" => 'nullable|date',
        ];
    }

    /* The student is in the courses already (OrderedCourses.php). Nothing for a free course
       $again  the order was cancelled and is confirmed now: its payments count again */
    public static function add(User $student, array $order, bool $again = false): void
    {
        $enrollments = Enrollment::where('user_id', $student->id)
            ->whereIn('course_id', array_column($order['items'], 'courseId'))->get()->keyBy('course_id');

        foreach (self::split($order) as ['courseId' => $course, 'price' => $price, 'paid' => $paid]) {
            if ($paid > 0 && $enrollments->has($course)) {
                self::addOne($enrollments[$course], $order, $price, $paid);
            }
        }
        if ($again) {
            self::ofOrder($order['number'])->update(['status' => Payment::STATUS_COMPLETED]);
        }
    }

    /* The order does not count any more. The payment stays in the list, but in no sum */
    public static function takeBack(string $number): void
    {
        self::ofOrder($number)->where('status', Payment::STATUS_COMPLETED)->update(['status' => Payment::STATUS_REFUNDED]);
    }

    /* The ids of all payments that came from the website */
    public static function ids(): \Illuminate\Database\Query\Builder
    {
        return DB::table('site_order_payments')->whereNotNull('payment_id')->select('payment_id');
    }

    private static function ofOrder(string $number): \Illuminate\Database\Eloquent\Builder
    {
        return Payment::whereIn('id', self::ids()->where('order_number', $number));
    }

    /* The coupon is for the whole order: every course gets its part. The last one gets what is left, so the sum is right */
    private static function split(array $order): array
    {
        $items = array_values($order['items']);
        $full = array_sum(array_column($items, 'price'));
        $left = (float) $order['total'];

        foreach ($items as $place => &$item) {
            $isLast = $place === count($items) - 1;
            $item['price'] = (float) ($item['price'] ?? 0);
            $item['paid'] = match (true) {
                $full <= 0 => 0.0,
                $isLast => round($left, 2),
                default => round($order['total'] * $item['price'] / $full),
            };
            $left -= $item['paid'];
        }

        return $items;
    }

    private static function addOne(Enrollment $enrollment, array $order, float $price, float $paid): void
    {
        DB::transaction(function () use ($enrollment, $order, $price, $paid) {
            $key = ['order_number' => $order['number'], 'course_id' => $enrollment->course_id];
            // Two requests at the same moment: only one gets the row
            if (DB::table('site_order_payments')->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()]) === 0) {
                return;
            }
            $method = $order['payment']['method'] ?? 'cash';
            $time = Carbon::parse($order['payment']['paidAt'] ?? $order['updatedAt'] ?? now())->timezone(config('app.timezone'));

            $payment = Payment::forceCreate([
                'user_id' => $enrollment->user_id,
                'enrollment_id' => $enrollment->id,
                'payment_method' => match (true) {
                    $method === 'eps' => Payment::PAYMENT_METHOD_EPS,
                    $method === 'bkash' && isset($order['payment']['paymentId']) => Payment::PAYMENT_METHOD_BKASH,
                    default => Payment::PAYMENT_METHOD_OFFLINE, // also the oldest orders, with a bKash number and no check
                },
                'bkash_payment_id' => $order['payment']['paymentId'] ?? null,
                'bkash_trx_id' => $order['payment']['trxId'] ?? null,
                'amount' => $paid,
                'subtotal' => $paid,
                'discount_amount' => max(0, $price - $paid),
                'platform_commission' => $paid,
                'instructor_earning' => 0,
                'commission_processed' => true, // or EduEx would give the teacher a share later
                'status' => Payment::STATUS_COMPLETED,
                'transaction_id' => $order['payment']['trxId'] ?? $order['payment']['transactionId'] ?? $order['number'],
                'notes' => "Order {$order['number']} of the website".(($order['payment']['mode'] ?? '') === 'sandbox' ? ', a test without real money' : ''),
                'created_at' => $time,
                'updated_at' => $time,
            ]);
            DB::table('site_order_payments')->where($key)->update(['payment_id' => $payment->id]);
            if (! $enrollment->payment_id || self::ids()->where('payment_id', $enrollment->payment_id)->exists()) {
                $enrollment->forceFill(['payment_id' => $payment->id])->saveQuietly();
            }
        });
    }
}
