window.addEventListener("pageshow", function (event) {
    if (event.persisted) {
        window.location.reload();
    }
});

document.addEventListener("DOMContentLoaded", function () {
    const questionSlides = document.querySelectorAll(".question-slide");
    const paletteButtons = document.querySelectorAll(".palette-btn");
    const prevBtn = document.getElementById("prevBtn");
    const nextBtn = document.getElementById("nextBtn");
    const submitBtn = document.getElementById("submitBtn");
    const examForm = document.getElementById("examForm");
    const timerDisplay = document.getElementById("timer");
    const timeInput = document.getElementById("time_remaining");

    let currentQuestion = 0;
    let timeLeft = parseInt(timerDisplay.dataset.examTime, 10) || 0;
    let isSubmitting = false;
    let countdown = null;

    // Show a question slide
    function showQuestion(index) {
        questionSlides.forEach((slide, i) => {
            slide.style.display = i === index ? "block" : "none";
            slide.classList.toggle("active", i === index);
        });

        paletteButtons.forEach((btn, i) => {
            btn.classList.toggle("active", i === index);
        });

        // Previous button state
        prevBtn.disabled = index === 0;

        // Next button label
        if (index === questionSlides.length - 1) {
            nextBtn.textContent = "Last Question";
        } else {
            nextBtn.textContent = "Next";
        }
    }

    // Update palette to show answered questions
    function updatePaletteAnswered() {
        questionSlides.forEach((slide, index) => {
            const radios = slide.querySelectorAll('input[type="radio"]');
            const answered = Array.from(radios).some(radio => radio.checked);

            if (answered) {
                paletteButtons[index].classList.add("answered");
            } else {
                paletteButtons[index].classList.remove("answered");
            }
        });
    }

    // Highlight selected option
    function updateSelectedOptionStyle() {
        questionSlides.forEach(slide => {
            const options = slide.querySelectorAll(".option-item");
            const radios = slide.querySelectorAll('input[type="radio"]');

            options.forEach(option => option.classList.remove("selected"));

            radios.forEach(radio => {
                if (radio.checked) {
                    const optionItem = radio.closest(".option-item");
                    if (optionItem) {
                        optionItem.classList.add("selected");
                    }
                }
            });
        });
    }

    // Format time mm:ss
    function formatTime(seconds) {
        const safeSeconds = Math.max(0, seconds);
        const mins = Math.floor(safeSeconds / 60);
        const secs = safeSeconds % 60;
        return String(mins).padStart(2, "0") + ":" + String(secs).padStart(2, "0");
    }

    // Submit exam safely
    function submitExam(auto = false) {
        if (isSubmitting) return;

        isSubmitting = true;

        if (countdown) {
            clearInterval(countdown);
        }

        // Ensure time does not go negative
        timeInput.value = Math.max(0, timeLeft);

        // Disable all buttons to prevent double submit
        submitBtn.disabled = true;
        prevBtn.disabled = true;
        nextBtn.disabled = true;

        paletteButtons.forEach(btn => btn.disabled = true);

        // Optional button text
        submitBtn.textContent = auto ? "Submitting..." : "Submitting...";

        // Submit form
        examForm.submit();
    }

    // Start countdown timer
    function startTimer() {
        timerDisplay.textContent = formatTime(timeLeft);
        timeInput.value = timeLeft;

        countdown = setInterval(() => {
            if (isSubmitting) {
                clearInterval(countdown);
                return;
            }

            timeLeft--;
            timeInput.value = Math.max(0, timeLeft);

            // Optional warning styles
            if (timeLeft <= 300) { // 5 mins
                timerDisplay.classList.add("warning");
            }

            if (timeLeft <= 60) { // 1 min
                timerDisplay.classList.add("danger");
            }

            if (timeLeft <= 0) {
                clearInterval(countdown);
                timeLeft = 0;
                timerDisplay.textContent = "00:00";
                alert("Time is up! Your exam will be submitted automatically.");
                submitExam(true);
                return;
            }

            timerDisplay.textContent = formatTime(timeLeft);
        }, 1000);
    }

    // Count answered questions
    function getAnsweredCount() {
        let answeredCount = 0;

        questionSlides.forEach(slide => {
            const radios = slide.querySelectorAll('input[type="radio"]');
            const answered = Array.from(radios).some(radio => radio.checked);

            if (answered) answeredCount++;
        });

        return answeredCount;
    }

    // Prevent accidental Enter key submission
    examForm.addEventListener("keydown", function (e) {
        if (e.key === "Enter") {
            e.preventDefault();
        }
    });

    // Next button
    nextBtn.addEventListener("click", function () {
        if (isSubmitting) return;

        if (currentQuestion < questionSlides.length - 1) {
            currentQuestion++;
            showQuestion(currentQuestion);
        }
    });

    // Previous button
    prevBtn.addEventListener("click", function () {
        if (isSubmitting) return;

        if (currentQuestion > 0) {
            currentQuestion--;
            showQuestion(currentQuestion);
        }
    });

    // Palette click
    paletteButtons.forEach((btn, index) => {
        btn.addEventListener("click", function () {
            if (isSubmitting) return;

            currentQuestion = index;
            showQuestion(currentQuestion);
        });
    });

    // Radio button change
    document.querySelectorAll('input[type="radio"]').forEach(radio => {
        radio.addEventListener("change", function () {
            if (isSubmitting) return;

            updatePaletteAnswered();
            updateSelectedOptionStyle();
        });
    });

    // Submit button
    submitBtn.addEventListener("click", function () {
        if (isSubmitting) return;

        const answeredCount = getAnsweredCount();
        const totalQuestions = questionSlides.length;
        const unansweredCount = totalQuestions - answeredCount;

        let message = "Are you sure you want to submit your exam?";

        if (unansweredCount > 0) {
            message = `You have answered ${answeredCount} out of ${totalQuestions} questions.\n` +
                      `${unansweredCount} question(s) are still unanswered.\n\n` +
                      "Are you sure you want to submit your exam?";
        }

        const confirmed = confirm(message);

        if (confirmed) {
            submitExam(false);
        }
    });

    // Prevent multiple manual form submits
    examForm.addEventListener("submit", function () {
        if (isSubmitting) return;
        isSubmitting = true;

        submitBtn.disabled = true;
        prevBtn.disabled = true;
        nextBtn.disabled = true;

        paletteButtons.forEach(btn => btn.disabled = true);

        submitBtn.textContent = "Submitting...";
    });

    // Initialize
    if (questionSlides.length > 0) {
        showQuestion(currentQuestion);
        updatePaletteAnswered();
        updateSelectedOptionStyle();
        startTimer();
    }
});