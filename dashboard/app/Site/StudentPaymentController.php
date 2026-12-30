<?php

namespace App\Site;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\View\View;

/* "Transaction" of the student, in place of the one of EduEx (Student\PaymentsController), with the same page:

   - its search found the payments of other students too
   - EPS was not in the list of methods, and "Total Paid" counted money that was given back
   - the times are the ones of Bangladesh */
class StudentPaymentController
{
    private const METHODS = [
        '' => 'All methods',
        Payment::PAYMENT_METHOD_EPS => 'EPS',
        Payment::PAYMENT_METHOD_OFFLINE => 'Cash',
    ];

    private const STATUSES = [
        '' => 'All statuses',
        Payment::STATUS_PENDING => 'Pending',
        Payment::STATUS_COMPLETED => 'Completed',
        Payment::STATUS_FAILED => 'Failed',
        Payment::STATUS_REFUNDED => 'Refunded',
    ];

    public function index(Request $request): View
    {
        $user = $request->user();
        $method = $this->choice($request, 'method', self::METHODS);
        $status = $this->choice($request, 'status', self::STATUSES);
        $search = $request->query('search');
        $search = is_string($search) ? mb_substr(trim($search), 0, 100) : '';
        $like = '%'.addcslashes($search, '%_\\').'%';

        $own = Payment::whereHas('enrollment', fn ($query) => $query->where('user_id', $user->id));
        $payments = (clone $own)
            ->with(['enrollment.course:id,title', 'coupon'])
            ->when($method, fn ($query) => $query->where('payment_method', $method))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($either) => $either
                ->where('transaction_id', 'like', $like)
                ->orWhereHas('enrollment.course', fn ($course) => $course->where('title', 'like', $like))))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();
        $payments->getCollection()->each(function (Payment $payment) {
            $payment->course_title = $payment->enrollment?->course?->title ?? 'Unknown Course';
            $payment->status_label = self::STATUSES[$payment->status];
            $payment->method_label = self::METHODS[$payment->payment_method] ?? ucfirst($payment->payment_method);
            $payment->created_at = $payment->created_at?->timezone(config('website.timezone')); // only for this page
        });

        $numbers = (clone $own)->toBase()->selectRaw('status, count(*) as number, sum(amount) as money')->groupBy('status')->get()->keyBy('status');
        $count = fn (string $name) => (int) ($numbers[$name]->number ?? 0);

        return view('student.payments.index', [
            'user' => $user,
            'payments' => $payments,
            'summary' => [
                'total_payments' => (int) $numbers->sum('number'),
                'completed_payments' => $count(Payment::STATUS_COMPLETED),
                'pending_payments' => $count(Payment::STATUS_PENDING),
                'failed_payments' => $count(Payment::STATUS_FAILED),
                'refunded_payments' => $count(Payment::STATUS_REFUNDED),
                'total_amount' => (float) ($numbers[Payment::STATUS_COMPLETED]->money ?? 0),
            ],
            'methodFilter' => $method,
            'statusFilter' => $status,
            'searchTerm' => $search,
            'methodOptions' => self::METHODS,
            'statusOptions' => self::STATUSES,
        ]);
    }

    /* null when nothing right was chosen */
    private function choice(Request $request, string $field, array $choices): ?string
    {
        $value = $request->query($field);

        return is_string($value) && $value !== '' && isset($choices[$value]) ? $value : null;
    }
}
