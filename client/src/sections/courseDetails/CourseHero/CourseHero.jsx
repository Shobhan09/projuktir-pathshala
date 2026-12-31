import { useLanguage } from '../../../context/LanguageContext';
import { pageText } from '../../../content/sections';
import { isShown } from '../../../utils/places';
import { findCategory, findType, getCourseDetails, getLength } from '../../../utils/courses';
import Container from '../../../components/Container/Container';
import Breadcrumb from '../../../components/Breadcrumb/Breadcrumb';
import Stars from '../../../components/Stars/Stars';
import AdmissionBox from '../AdmissionBox/AdmissionBox';
import './CourseHero.css';

/* mode: online or offline, for the box of the batch */
export default function CourseHero({ course, mode }) {
    const { t, formatNumber } = useLanguage();
    const length = getLength(course);
    const category = findCategory(course.category);
    const type = findType(course.type);
    const mentorName = t(course.mentor);

    return (
        <section className="course-hero">
            <Container>
                <div className="course-hero-text">
                    <Breadcrumb
                        links={[{ text: t(pageText.allCourses), link: '/courses' }]}
                        pageName={t(category.name)}
                    />

                    <div className="course-hero-tags">
                        <span className={`course-type ${course.type}`}>
                            {course.type !== 'live' && <i className={type.icon}></i>}
                            {t(type.name)}
                        </span>
                        {course.label === 'best' && <span className="course-flag">★ {t(pageText.best)}</span>}
                        {course.label === 'new' && (
                            <span className="course-flag new">✦ {t(pageText.new)}</span>
                        )}
                        <span>
                            <i className={category.icon}></i> {t(category.name)}
                        </span>
                    </div>

                    <h1>{course.title}</h1>
                    <p className="course-hero-about">{t(getCourseDetails(course).description)}</p>

                    <div className="course-hero-info">
                        <span>
                            {course.reviews > 0 ? (
                                <>
                                    <b>{course.rating.toFixed(1)}</b>
                                    <Stars rating={course.rating} />({formatNumber(course.reviews)}{' '}
                                    {t(pageText.reviews)})
                                </>
                            ) : (
                                <>
                                    <i className="fa-regular fa-star"></i>
                                    {t(pageText.noReviews)}
                                </>
                            )}
                        </span>
                        <span>
                            <i className="fa-solid fa-user-group"></i>
                            {formatNumber(course.students)} {t(pageText.students)}
                        </span>
                        <span>
                            <i className="fa-solid fa-video"></i>
                            {formatNumber(course.classes) + t(pageText.classes)}
                        </span>
                        {course.projects && (
                            <span>
                                <i className="fa-solid fa-list-check"></i>
                                {formatNumber(course.projects) + t(pageText.projects)}
                            </span>
                        )}
                        <span>
                            <i className="fa-regular fa-calendar"></i>
                            {formatNumber(length.count)} {t(pageText[length.unit])}
                        </span>
                        <span>
                            <i className="fa-solid fa-language"></i>
                            {t(pageText.language)}
                        </span>
                        <span>
                            <i className="fa-solid fa-rotate"></i>
                            {t(pageText.updated)}
                        </span>
                    </div>

                    <div className="course-hero-mentor">
                        <span className="letter">{mentorName.charAt(0)}</span>
                        <div>
                            <small>{t(pageText.mentor)}</small>
                            <b>{mentorName}</b>
                        </div>
                    </div>

                    {isShown('courseDetails.batches') && <AdmissionBox course={course} mode={mode} />}
                </div>
            </Container>
        </section>
    );
}
