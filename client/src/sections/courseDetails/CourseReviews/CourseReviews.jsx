import { useLanguage } from '../../../context/LanguageContext';
import { courseReviews } from '../../../content/sections';
import { getRatingShares } from '../../../utils/courses';
import { getDateText } from '../../../utils/dates';
import ContentBlock from '../../../components/ContentBlock/ContentBlock';
import Stars from '../../../components/Stars/Stars';
import './CourseReviews.css';

const COLORS = ['red', 'blue', 'sky'];

/* The reviews that students wrote in their dashboard. A course with reviews from before the website shows the ones for
   all courses after them, until there are three */
function getReviews({ studentReviews = [], earlierReviews }) {
    const own = studentReviews.map(({ name, text, rating, date }, index) => ({
        ...{ name: { bn: name, en: name }, text: { bn: text, en: text }, rating },
        ...{ date: getDateText(date), color: COLORS[index % COLORS.length] },
    }));
    return earlierReviews && own.length < 3 ? [...own, ...courseReviews.list] : own;
}

export default function CourseReviews({ course }) {
    const { t, toDigits, formatNumber } = useLanguage();

    if (!course.reviews) {
        return (
            <ContentBlock id="reviews" icon="fa-solid fa-star" title={t(courseReviews.title)}>
                <p>{t(courseReviews.empty)}</p>
            </ContentBlock>
        );
    }

    return (
        <ContentBlock id="reviews" icon="fa-solid fa-star" title={t(courseReviews.title)}>
            <div className="rating-summary">
                <div className="rating-score">
                    <b>{course.rating.toFixed(1)}</b>
                    <Stars rating={course.rating} />
                    <small>{formatNumber(course.reviews) + t(courseReviews.basedOn)}</small>
                </div>

                {/* Five stars, four stars, ... one star */}
                <ul className="rating-bars">
                    {getRatingShares(course).map((share, index) => (
                        <li key={index}>
                            <span>
                                {toDigits(5 - index)} <i className="fa-solid fa-star"></i>
                            </span>
                            <span className="rating-bar">
                                <span style={{ width: `${share}%` }}></span>
                            </span>
                            <span>{toDigits(share)}%</span>
                        </li>
                    ))}
                </ul>
            </div>

            <div className="course-reviews">
                {getReviews(course).map((review, index) => (
                    <div key={index} className="course-review">
                        <div className="course-review-person">
                            <span className={`letter ${review.color}`}>{t(review.name).charAt(0)}</span>
                            <div>
                                <b>{t(review.name)}</b>
                                <small>{t(review.date)}</small>
                            </div>
                        </div>
                        <Stars rating={review.rating ?? 5} />
                        <p>{t(review.text)}</p>
                    </div>
                ))}
            </div>
        </ContentBlock>
    );
}
