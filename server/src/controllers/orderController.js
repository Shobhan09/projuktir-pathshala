import { randomInt } from 'node:crypto';
import { messages } from '../constants/messages.js';
import { config } from '../config/env.js';
import { Order } from '../models/Order.js';
import { ApiError } from '../utils/ApiError.js';
import { checkForm, oneOf, phone, text } from '../utils/checkForm.js';
import { sendOrderNotice } from '../utils/emails.js';
import { hasEps, makeTransactionId, startPayment } from '../utils/eps.js';
import { askAboutPayment } from '../utils/epsOrders.js';
import { readCoupon, readItems } from '../utils/prices.js';

const METHODS = ['cash', 'eps']; // the ids in checkoutPage.paymentMethods

/* GET /api/orders: the orders of the signed in student, the newest first.
   An online payment that did not work is no order for the student */
export async function getMyOrders(request, response) {
    const orders = await Order.find({ user: request.user._id }).sort({ createdAt: -1 });
    await Promise.all(orders.filter(isWaitingForEps).map((order) => askAboutPayment(order)));
    const isShown = ({ status, payment }) => status !== 'cancelled' || payment?.method !== 'eps' || payment.paidAt;
    response.json({ orders: orders.filter(isShown).map(toPublic) });
}

/* POST /api/orders/coupon  { code, items }: what the coupon takes off */
export async function checkCoupon(request, response) {
    const items = await readItems(request.body?.items);
    response.json(await readCoupon(request.body.code, items));
}

/* POST /api/orders  { items, coupon, total, name, phone, method }
   total: what the student saw. When a price has changed since then, nothing is saved.
   Gives { order }, for EPS also payUrl: the page where the student pays */
export async function addOrder(request, response) {
    const { user, body } = request;
    const items = await readItems(body?.items);
    const coupon = body.coupon ? await readCoupon(body.coupon, items) : null;
    const total = items.reduce((sum, { price }) => sum + price, 0) - (coupon?.discount || 0);

    const { name, phone: mobile, method } = checkForm(body, {
        name: text(2, 60),
        phone,
        ...(total > 0 && { method: oneOf(METHODS) }),
    });
    if (body.total !== total) throw new ApiError(409, messages.priceChanged);
    const isEps = method === 'eps';
    if (isEps && !hasEps) throw new ApiError(503, messages.epsOff);
    await checkNotBought(user, items);

    const transactionId = isEps ? makeTransactionId() : undefined;
    const payUrl =
        isEps && (await startPayment({ transactionId, total, name, phone: mobile, email: user.email, items }));

    const order = await saveOrder({
        user: user._id,
        name,
        phone: mobile,
        email: user.email,
        items,
        coupon: coupon?.code,
        discount: coupon?.discount,
        total,
        payment: total > 0 ? { method, ...(isEps && { transactionId }) } : undefined,
        status: total > 0 ? 'pending' : 'confirmed', // nothing to check in a free order
    });
    if (!isEps) sendOrderNotice(order); // for EPS when the money is there: epsOrders.js
    response.status(201).json({ order: toPublic(order), ...(payUrl && { payUrl }) });
}

/* /api/orders/eps/<transactionId>, or with /back at the end when the student did not pay: EPS sends the
   student back here. What stands in the address does not count for the money, we ask EPS */
export async function finishEps(request, response) {
    const order = await Order.findOne({
        'payment.method': 'eps',
        'payment.transactionId': String(request.params.transactionId),
    });
    if (order && !order.payment.paidAt) await askAboutPayment(order, request.params.result === 'back');

    const isOpen = order && order.status !== 'cancelled';
    response.redirect(303, `${config.siteUrl}${isOpen ? `/orders?new=${order.number}` : '/checkout?payment=failed'}`);
}

function isWaitingForEps({ status, payment }) {
    return status === 'pending' && payment?.method === 'eps';
}

async function checkNotBought(user, items) {
    const orders = await Order.find({ user: user._id });

    // The student left the page of EPS and tries again. The old payment may be there after all
    for (const order of orders.filter(isWaitingForEps).filter((order) => hasCourse(order, items))) {
        await askAboutPayment(order, true);
    }
    const ids = orders
        .filter(({ status }) => status !== 'cancelled')
        .flatMap((order) => order.items.map(({ courseId }) => courseId));

    if (items.some(({ courseId }) => ids.includes(courseId))) {
        throw new ApiError(409, messages.alreadyBought);
    }
}

function hasCourse(order, items) {
    return order.items.some((bought) => items.some(({ courseId }) => courseId === bought.courseId));
}

async function saveOrder(fields, triesLeft = 5) {
    try {
        return await Order.create({ ...fields, number: `PP-${randomInt(100000, 1000000)}` });
    } catch (error) {
        if (error.code !== 11000) throw error;
        if (error.keyPattern.number && triesLeft > 0) return saveOrder(fields, triesLeft - 1);
        throw new ApiError(409, messages.paymentUsed);
    }
}

function toPublic({ number, items, coupon, discount, total, payment, status, createdAt }) {
    return { number, items, coupon, discount, total, payment, status, createdAt };
}
