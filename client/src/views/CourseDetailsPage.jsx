'use client';

import { useState } from 'react';
import { useNavigate, useParams } from '../router/router';
import { useLanguage } from '../context/LanguageContext';
import { useCart } from '../context/CartContext';
import { batches, pageText, studentVideos, seminarText } from '../content/sections';
import { isShown } from '../utils/places';
import { usePageTitle } from '../hooks/usePageTitle';
import { useToast } from '../hooks/useToast';
import { findCourseAt, getBatches, getModes, getPrices, showsBatches } from '../utils/courses';
import Button from '../components/Button/Button';
import Container from '../components/Container/Container';
import EmptyMessage from '../components/EmptyMessage/EmptyMessage';
import Section from '../components/Section/Section';
import CourseHero from '../sections/courseDetails/CourseHero/CourseHero';
import SectionTabs from '../sections/courseDetails/SectionTabs/SectionTabs';
import Overview from '../sections/courseDetails/Overview/Overview';
import Curriculum from '../sections/courseDetails/Curriculum/Curriculum';
import Batches from '../sections/courseDetails/Batches/Batches';
import Requirements from '../sections/courseDetails/Requirements/Requirements';
import CourseMentor from '../sections/courseDetails/CourseMentor/CourseMentor';
import Career from '../sections/courseDetails/Career/Career';
import CourseReviews from '../sections/courseDetails/CourseReviews/CourseReviews';
import CourseFaq from '../sections/courseDetails/CourseFaq/CourseFaq';
import EnrollCard from '../sections/courseDetails/EnrollCard/EnrollCard';
import SeminarCard from '../sections/courseDetails/SeminarCard/SeminarCard';
import StudentVideos from '../sections/courseDetails/StudentVideos/StudentVideos';
import RelatedCourses from '../sections/courseDetails/RelatedCourses/RelatedCourses';
import MobileEnrollBar from '../sections/courseDetails/MobileEnrollBar/MobileEnrollBar';
import Partners from '../sections/shared/Partners/Partners';
import SisterConcerns from '../sections/shared/SisterConcerns/SisterConcerns';
import PaymentMethods from '../sections/shared/PaymentMethods/PaymentMethods';
import './CourseDetailsPage.css';

/* /courses/advanced-excel-with-ai. app/courses/[id]/page.jsx sends old links on to it */
export default function CourseDetailsPage() {
    const { id } = useParams();
    const course = findCourseAt(id);

    return (
        <>
            {/* The key starts the page again when another course is opened */}
            {course ? <CourseDetails key={course.id} course={course} /> : <CourseNotFound />}

            {isShown('courseDetails.partners') && <Partners background="white" />}
            {isShown('courseDetails.sisterConcerns') && <SisterConcerns background="light" />}
            {isShown('courseDetails.paymentMethods') && <PaymentMethods background="white" />}
        </>
    );
}

function CourseDetails({ course }) {
    const { t } = useLanguage();
    const navigate = useNavigate();
    const { cart, putInCart } = useCart();
    const modeInCart = cart.find(({ courseId }) => courseId === course.id)?.mode;
    const modes = getModes(course).map(({ id }) => id);
    const isClosed = modes.length === 0; // no batch is open right now
    const [chosen, setMode] = useState(modeInCart);
    // online, offline or recorded. The price of a closed course is the one of its next batch
    const mode = modes.includes(chosen) ? chosen : (modes[0] ?? getBatches(course)[0]?.id ?? 'online');
    const [toast, showToast] = useToast();

    usePageTitle({
        bn: `${course.title} | ${pageText.siteName.bn}`,
        en: `${course.title} | ${pageText.siteName.en}`,
    });

    const prices = getPrices(course, mode);

    function enroll(chosenMode) {
        if (!modes.includes(chosenMode)) return navigate('/contact');
        putInCart(course.id, chosenMode);
        navigate('/cart');
    }

    return (
        <>
            <CourseHero course={course} mode={mode} />

            <Container className="course-details">
                {/* Left: everything about the course */}
                <div className="course-details-main">
                    {isShown('courseDetails.sectionTabs') && <SectionTabs hidden={showsBatches(course) ? [] : ['batches']} />}
                    {isShown('courseDetails.overview') && <Overview course={course} />}
                    {isShown('courseDetails.curriculum') && (
                        <Curriculum course={course} onEnroll={() => enroll(mode)} />
                    )}
                    {isShown('courseDetails.batches') && showsBatches(course) && <Batches course={course} onEnroll={enroll} />}
                    {isShown('courseDetails.requirements') && <Requirements course={course} />}
                    {isShown('courseDetails.courseMentor') && <CourseMentor course={course} />}
                    {isShown('courseDetails.career') && <Career course={course} />}
                    {isShown('courseDetails.courseReviews') && <CourseReviews course={course} />}
                    {isShown('courseDetails.courseFaq') && <CourseFaq course={course} />}
                </div>

                {/* Right: price card, free seminar and videos */}
                <aside className="course-details-side">
                    <div className="course-details-enroll">
                        <EnrollCard
                            course={course}
                            prices={prices}
                            mode={mode}
                            onModeChange={setMode}
                            onEnroll={() => enroll(mode)}
                            showToast={showToast}
                            closedText={isClosed ? batches.closed.button : null}
                        />
                    </div>

                    <div className="course-details-extra">
                        {isShown('courseDetails.seminarText') && (
                            <>
                                <p className="side-title">
                                    <i className="fa-solid fa-chalkboard-user"></i>
                                    {t(seminarText.title)}
                                </p>
                                <SeminarCard course={course} />
                            </>
                        )}

                        {isShown('courseDetails.studentVideos') && (
                            <>
                                <p className="side-title">
                                    <i className="fa-solid fa-user-graduate"></i>
                                    {t(studentVideos.title)}
                                </p>
                                <StudentVideos />
                            </>
                        )}
                    </div>
                </aside>
            </Container>

            <RelatedCourses course={course} showToast={showToast} />
            <MobileEnrollBar
                prices={prices}
                onEnroll={() => enroll(mode)}
                closedText={isClosed ? batches.closed.button : null}
            />
            {toast}
        </>
    );
}

function CourseNotFound() {
    const { t } = useLanguage();
    usePageTitle(pageText.notFound);

    return (
        <Section>
            <Container>
                <EmptyMessage icon="fa-solid fa-circle-question" title={t(pageText.notFound)}>
                    <Button link="/courses">{t(pageText.backToCourses)}</Button>
                </EmptyMessage>
            </Container>
        </Section>
    );
}
