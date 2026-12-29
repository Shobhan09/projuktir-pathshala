import { useState } from 'react';
import { useLanguage } from '../../../context/LanguageContext';
import { courseFaq, pageText } from '../../../content/sections';
import { getLength } from '../../../utils/courses';
import ContentBlock from '../../../components/ContentBlock/ContentBlock';
import FaqItem from '../../../components/FaqItem/FaqItem';
import './CourseFaq.css';

export default function CourseFaq({ course }) {
    const { t, toDigits } = useLanguage();
    const [openIndex, setOpenIndex] = useState(0); // the first answer is open at the start

    const { count, unit } = getLength(course);

    // The text says "{months} months". A course can also have days, or one month
    function getAnswer(item) {
        return t(item.answer)
            .replace(/\{months\}( months| মাস)?/, (found, word) => toDigits(count) + (word ? ` ${t(pageText[unit])}` : ''))
            .replace('{classes}', toDigits(course.classes));
    }

    return (
        <ContentBlock id="faq" icon="fa-solid fa-circle-question" title={t(courseFaq.title)}>
            <div className="course-faq">
                {courseFaq.items.map((item, index) => (
                    <FaqItem
                        key={index}
                        question={t(item.question)}
                        answer={getAnswer(item)}
                        isOpen={index === openIndex}
                        onClick={() => setOpenIndex(index === openIndex ? null : index)}
                    />
                ))}
            </div>
        </ContentBlock>
    );
}
