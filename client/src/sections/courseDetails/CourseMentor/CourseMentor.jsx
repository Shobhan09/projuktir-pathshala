import { useLanguage } from '../../../context/LanguageContext';
import { courseMentor } from '../../../content/sections';
import { countMentorStudents, findCategory } from '../../../utils/courses';
import ContentBlock from '../../../components/ContentBlock/ContentBlock';
import './CourseMentor.css';

export default function CourseMentor({ course }) {
    const { t, formatNumber } = useLanguage();
    const name = t(course.mentor);
    const students = countMentorStudents(course);

    return (
        <ContentBlock id="mentor" icon="fa-solid fa-chalkboard-user" title={t(courseMentor.title)}>
            <div className="course-teacher">
                <div className="course-teacher-letter">{name.charAt(0)}</div>
                <div>
                    <h3>{name}</h3>
                    <span className="course-teacher-role">{t(findCategory(course.category).name)}</span>
                    {course.mentorAbout && <p>{t(course.mentorAbout)}</p>}

                    <div className="course-teacher-info">
                        {course.reviews > 0 && (
                            <span>
                                <i className="fa-solid fa-star"></i>
                                {course.rating.toFixed(1)} {t(courseMentor.rating)}
                            </span>
                        )}
                        {students > 0 && (
                            <span>
                                <i className="fa-solid fa-user-graduate" style={{ color: 'var(--blue)' }}></i>
                                {formatNumber(students)} {t(courseMentor.taught)}
                            </span>
                        )}
                        {course.mentorYears && (
                            <span>
                                <i className="fa-solid fa-award" style={{ color: 'var(--red)' }}></i>
                                {t(course.mentorYears)} {t(courseMentor.experience)}
                            </span>
                        )}
                    </div>
                </div>
            </div>
        </ContentBlock>
    );
}
