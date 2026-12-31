import { permanentRedirect, redirect } from 'next/navigation';
import { courseInfo, pageInfo } from '../../../server/pageInfo';
import { loadContent } from '../../../server/website';
import { courseLink, findCourseAt } from '../../../utils/courses';
import CourseDetailsPage from '../../../views/CourseDetailsPage';

export const generateMetadata = pageInfo(courseInfo);

export default async function Page({ params, searchParams }) {
    const { id } = await params;
    const newLink = await findNewLink(id);
    if (newLink) {
        const query = new URLSearchParams(Object.entries(await searchParams).flatMap(toPairs)).toString();
        const target = newLink + (query && `?${query}`);
        // A name can be given back to the course later, so the browser may not remember that one for ever
        if (/^\d+$/.test(id)) permanentRedirect(target);
        redirect(target);
    }
    return <CourseDetailsPage />;
}

/* For /courses/38 or an earlier name of the course: its address now */
async function findNewLink(id) {
    let courses;
    try {
        ({ courses } = await loadContent());
    } catch {
        return null; // the server does not answer: the website says so (app/layout.jsx)
    }
    const course = findCourseAt(id, courses);
    const link = course && courseLink(course);
    return link && link !== `/courses/${id}` ? link : null;
}

/* ?a=1&a=2 is { a: ['1', '2'] } */
function toPairs([name, value]) {
    return [value].flat().map((one) => [name, one]);
}
