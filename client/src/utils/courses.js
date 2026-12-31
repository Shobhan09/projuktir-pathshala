import { batches, categoryDetails, courseCategories, courseTypes } from '../content/sections';
import { courses, whenFilled } from '../content/siteData';

export function findCourse(id) {
    return courses.find((course) => course.id === id);
}

/* The course of /courses/advanced-excel-with-ai. Also with its number or an earlier name: old links */
export function findCourseAt(address, list = courses) {
    return (
        list.find((course) => course.slug === address) ??
        list.find((course) => String(course.id) === address || course.oldSlugs?.includes(address))
    );
}

export function findCategory(id) {
    return courseCategories.find((category) => category.id === id);
}

export function findType(id) {
    return courseTypes.find((type) => type.id === id);
}

/* What the course teaches: { description, learn, tools, audience, needs, modules, jobs }.
   What the course does not have itself comes from its category, but not the tools: only the ones the teacher gave */
export function getCourseDetails(course) {
    const details = categoryDetails.find((item) => item.id === course.category);
    return { ...details, tools: [], ...course.details };
}

/* /courses/advanced-excel-with-ai. Without a name of its own: /courses/3 */
export function courseLink(course) {
    return `/courses/${course.slug ?? course.id}`;
}

/* All courses of a category */
export function categoryLink(category) {
    return `/courses?cat=${category.id}`;
}

/* The two parts of the all courses page: "batch" (online and offline) and "recorded" (videos and free) */
export function getGroup(course) {
    return isSelfPaced(course) ? 'recorded' : 'batch';
}

/* countCourses('batch', 'category', 'web') or countCourses('batch', 'type', 'live') */
export function countCourses(group, field, id) {
    return courses.filter((course) => getGroup(course) === group && course[field] === id).length;
}

/* Discount in percent, 0 when there is none */
export function getDiscount(course) {
    if (course.price === 0 || course.oldPrice <= course.price) {
        return 0;
    }
    return Math.round((1 - course.price / course.oldPrice) * 100);
}

/* Recorded and free courses have no batches: they start at any time */
export function isSelfPaced(course) {
    return course.type === 'video' || course.type === 'free';
}

/* The ways to learn: { id, name } */
const modes = [];
whenFilled(() => {
    modes.splice(0, modes.length, ...batches.list.map(({ id, name }) => ({ id, name })), {
        id: 'recorded',
        name: batches.recorded.name,
        start: batches.selfPaced.start,
    });
});

export function findMode(id) {
    return modes.find((mode) => mode.id === id);
}

/* The ways the course can be bought now: online and offline, or only recorded for a course without batches.
   Empty while no batch of the course is open */
export function getModes(course) {
    if (isSelfPaced(course)) return [findMode('recorded')];
    return getBatches(course)
        .filter(({ status }) => status === 'open')
        .map(({ id, name, startDate }) => ({ id, name, start: startDate }));
}

/* Without batches of its own the page of the course shows none. Recorded and free courses show "Start now" */
export function showsBatches(course) {
    return isSelfPaced(course) || Boolean(course.batches);
}

/* { ...the texts of online or offline, number, place, startDay, startDate, endDate, time, support, seats, seatsLeft,
     admissionEnds, daysLeft, status }
   status  "open", "upcoming", "full" or "closed"
   place   5 of WEB-05
   number  WEB-05

   A course without batches of its own can be bought, online and offline, but it has no dates, times and seats

   Two open batches of the same kind come one after the other. The server takes the same one (utils/prices.js) */
export function getBatches(course) {
    if (!course.batches) {
        return batches.list.map(({ id, type, name, title, extraPrice }) => ({
            ...{ id, type, name, title, extraPrice },
            status: 'open',
        }));
    }
    const firstOpen = (mode) => course.batches.find((batch) => batch.mode === mode && batch.status === 'open');

    return course.batches
        .filter((batch) => batch.status !== 'open' || batch === firstOpen(batch.mode))
        .map(({ name: number, number: place, mode, ...batch }) => {
            const { id, type, name, title, extraPrice } = batches.list.find((item) => item.id === mode);
            return { ...batch, id, type, name, title, extraPrice, number, place };
        });
}

/* { count: 7, unit: 'days' }, "months" or "month" */
export function getLength({ days, months }) {
    if (days) return { count: days, unit: 'days' };
    return { count: months, unit: months === 1 ? 'month' : 'months' };
}

/* The price in this mode. The server counts the same (server/src/utils/prices.js) */
export function getPrices(course, mode) {
    const { price, oldPrice } = course;

    if (isSelfPaced(course)) return { price, oldPrice };

    const { extraPrice } = batches.list.find(({ id }) => id === mode);
    return { price: price + extraPrice, oldPrice: oldPrice + extraPrice };
}

/* Open batches (with seats left) and upcoming batches announced in the dashboard: [{ course, batch, price }] */
export function getOpenBatches() {
    return courses
        .filter((course) => !isSelfPaced(course) && course.batches)
        .sort((a, b) => (b.addedOrder ?? 0) - (a.addedOrder ?? 0))
        .flatMap((course) =>
            getBatches(course)
                .filter(({ status, seatsLeft }) => (status === 'open' && seatsLeft !== 0) || status === 'upcoming')
                .map((batch) => ({ course, batch, price: getPrices(course, batch.id).price }))
        )
        .sort((a, b) => (a.batch.status === b.batch.status ? 0 : a.batch.status === 'open' ? -1 : 1));
}

/* Three more courses: first from the same category, then the most popular ones */
export function getRelatedCourses(course) {
    const others = courses.filter((item) => item.id !== course.id);
    const sameCategory = others.filter((item) => item.category === course.category);
    const popular = others.filter((item) => item.category !== course.category).sort((a, b) => b.students - a.students);

    return [...sameCategory, ...popular].slice(0, 3);
}

/* The paid courses with the most students */
export function getPopularCourses(count) {
    return courses
        .filter((course) => course.price > 0)
        .sort((a, b) => b.students - a.students)
        .slice(0, count);
}

/* The videos of the free classes by their place, such as { '0.1': 'https://…' }: the classes with "Free preview",
   and for the first module the links that the admin gave */
export function getFreeVideos({ freeLessons = [], freeVideos = [] }) {
    return {
        ...Object.fromEntries(freeVideos.map((video, lesson) => [`0.${lesson}`, video])),
        ...Object.fromEntries(freeLessons.map(({ module, lesson, video }) => [`${module}.${lesson}`, video])),
    };
}

/* The students in all courses of the mentor of this course */
export function countMentorStudents({ mentor }) {
    return courses.filter((course) => course.mentor.en === mentor.en).reduce((sum, { students }) => sum + students, 0);
}

/* How many percent gave five, four, three, two and one star. Reviews from before the website have only an average */
export function getRatingShares(course) {
    if (course.stars) return course.stars.map((count) => Math.round((count / course.reviews) * 100));
    const five = Math.min(95, Math.round((course.rating - 4) * 85));
    return [five, Math.max(0, 94 - five), 4, 1, 1];
}
