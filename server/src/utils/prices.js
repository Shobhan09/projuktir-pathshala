import { createHash } from 'node:crypto';
import { messages } from '../constants/messages.js';
import { getSection } from '../content/sections.js';
import { Offer } from '../models/Offer.js';
import { ApiError } from './ApiError.js';
import { getCourses } from './lists.js';

/* The prices of an order. The browser shows the same ones (client/src/utils/courses.js),
   but only these count: a visitor can change everything in the browser. */

export const MAX_ITEMS = 20;

/* The batch a student gets now, online or offline: the first one that is open. EduEx decides which ones are. A course
   without "batches" has no numbered ones, and is always open (the same in client/src/utils/courses.js) */
function findBatch(course, mode) {
    return course.batches?.find((batch) => batch.mode === mode && batch.status === 'open');
}

/* A course is either in batches, online and offline, or recorded. Free courses are recorded */
function getModes(course) {
    const isSelfPaced = course.type === 'video' || course.type === 'free';
    return isSelfPaced ? ['recorded'] : ['online', 'offline'];
}

/* price: what the student pays, oldPrice: the regular price */
function getPrices(course, mode, batches) {
    const { price, oldPrice } = course;

    if (price === 0 || mode === 'recorded') return { price, oldPrice };

    const { extraPrice } = batches.list.find(({ id }) => id === mode);
    return { price: price + extraPrice, oldPrice: oldPrice + extraPrice };
}

/* sent: [{ courseId: 3, mode: 'online' }]. Gives the same with { title, price, oldPrice, version } */
export async function readItems(sent) {
    const items = Array.isArray(sent) ? sent : [];
    const ids = items.map((item) => item?.courseId);
    const isRight = ids.every(Number.isInteger) && new Set(ids).size === ids.length;
    if (items.length === 0 || items.length > MAX_ITEMS || !isRight) {
        throw new ApiError(400, messages.wrongCart);
    }

    const [courses, batches] = await Promise.all([getCourses(), getSection('batches')]);

    return items.map(({ courseId, mode }) => {
        const course = courses.find(({ id }) => id === courseId);
        if (!course || !getModes(course).includes(mode)) throw new ApiError(400, messages.wrongCart);
        const batch = findBatch(course, mode)?.name;
        if (course.batches && mode !== 'recorded' && !batch) throw new ApiError(409, fillTitle(messages.batchClosed, course));
        return { courseId, title: course.title, mode, ...(batch && { batch }), ...getPrices(course, mode, batches), version: getVersion(course) };
    });
}

function fillTitle({ bn, en }, { title }) {
    return { bn: bn.replace('{title}', () => title), en: en.replace('{title}', () => title) };
}

/* Another one when a module or a class is new, gone or has another name. Another order of them is no change */
function getVersion(course) {
    const modules = (course.details?.modules ?? []).map(({ title, lessons = [] }) =>
        JSON.stringify([title, lessons.map((lesson) => JSON.stringify(lesson)).sort()])
    );
    return createHash('sha256').update(JSON.stringify(modules.sort())).digest('hex').slice(0, 16);
}

/* The coupon counts from the regular price. A price that is already lower stays.
   Gives { code, discount }, the discount in taka */
export async function readCoupon(sent, items) {
    const code = String(sent).trim().toUpperCase();
    const offer = await Offer.findOne({ coupon: code }).lean();

    if (!offer) refuseCoupon(messages.wrongCoupon);
    if (!isRunning(offer, new Date())) refuseCoupon(messages.closedCoupon);

    const discount = items.reduce((sum, { mode, price, oldPrice }) => {
        const percent = offer.modeDiscounts?.[mode] ?? offer.discount;
        const couponPrice = Math.round((oldPrice * (100 - percent)) / 100);
        return sum + Math.max(0, price - couponPrice);
    }, 0);

    if (discount === 0) refuseCoupon(messages.uselessCoupon);
    return { code, discount };
}

function refuseCoupon(message) {
    throw new ApiError(400, message, { coupon: message });
}

/* The same days as on the offers page (client/src/utils/offers.js) */
function isRunning(offer, now) {
    const isBetween = (start, end) =>
        new Date(`${start}T00:00:00+06:00`) <= now && now <= new Date(`${end}T23:59:59+06:00`);

    if (offer.dates?.length) return offer.dates.some(({ start, end }) => isBetween(start, end));

    const { start, end } = offer.everyYear;
    const thisYear = now.getFullYear();
    return [thisYear - 1, thisYear, thisYear + 1].some((year) => {
        const endYear = end < start ? year + 1 : year; // 28 December to 5 January
        return isBetween(`${year}-${start}`, `${endYear}-${end}`);
    });
}
