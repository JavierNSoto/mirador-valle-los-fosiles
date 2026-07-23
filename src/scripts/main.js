// src/scripts/main.js

const header = document.querySelector("#site-header");
const menuToggle = document.querySelector("#menu-toggle");
const navigation = document.querySelector("#main-navigation");
const navigationLinks = document.querySelectorAll(".main-navigation a");

// Header al hacer scroll
const updateHeader = () => {
    header?.classList.toggle("is-scrolled", window.scrollY > 40);
};

updateHeader();
window.addEventListener("scroll", updateHeader, { passive: true });

// Menú móvil
const closeMenu = () => {
    menuToggle?.classList.remove("is-active");
    navigation?.classList.remove("is-open");
    document.body.classList.remove("menu-open");
    menuToggle?.setAttribute("aria-expanded", "false");
    menuToggle?.setAttribute("aria-label", "Abrir menú de navegación");
};

menuToggle?.addEventListener("click", () => {
    const isOpen = navigation?.classList.toggle("is-open") ?? false;

    menuToggle.classList.toggle("is-active", isOpen);
    document.body.classList.toggle("menu-open", isOpen);
    menuToggle.setAttribute("aria-expanded", String(isOpen));
    menuToggle.setAttribute(
        "aria-label",
        isOpen ? "Cerrar menú de navegación" : "Abrir menú de navegación"
    );
});

navigationLinks.forEach((link) => {
    link.addEventListener("click", closeMenu);
});

document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") {
        closeMenu();
    }
});

window.addEventListener("resize", () => {
    if (window.innerWidth > 980) {
        closeMenu();
    }
});

// Sección activa del menú
const sections = document.querySelectorAll("main section[id]");

const sectionObserver = new IntersectionObserver(
    (entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;

            navigationLinks.forEach((link) => {
                const isActive =
                    link.getAttribute("href") === `#${entry.target.id}`;

                link.classList.toggle("is-active", isActive);
            });
        });
    },
    {
        rootMargin: "-35% 0px -55% 0px",
        threshold: 0,
    }
);

sections.forEach((section) => sectionObserver.observe(section));

// Animaciones de entrada
const revealElements = document.querySelectorAll(".reveal");

const revealObserver = new IntersectionObserver(
    (entries, observer) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;

            entry.target.classList.add("is-visible");
            observer.unobserve(entry.target);
        });
    },
    {
        threshold: 0.12,
    }
);

revealElements.forEach((element) => {
    revealObserver.observe(element);
});

// Galería
const galleryModal = document.querySelector("#gallery-modal");
const galleryModalImage = document.querySelector("#gallery-modal-image");
const galleryClose = document.querySelector("#gallery-close");
const galleryItems = document.querySelectorAll("[data-gallery-image]");

galleryItems.forEach((item) => {
    item.addEventListener("click", () => {
        const imageSource = item.dataset.galleryImage;
        const imageAlt = item.dataset.galleryAlt || "Fotografía ampliada";

        if (!imageSource || !galleryModal || !galleryModalImage) return;

        galleryModalImage.src = imageSource;
        galleryModalImage.alt = imageAlt;
        galleryModal.showModal();
    });
});

galleryClose?.addEventListener("click", () => {
    galleryModal?.close();
});

galleryModal?.addEventListener("click", (event) => {
    if (event.target === galleryModal) {
        galleryModal.close();
    }
});

galleryModal?.addEventListener("close", () => {
    if (!galleryModalImage) return;

    galleryModalImage.src = "";
    galleryModalImage.alt = "";
});

// Formulario
const contactForm = document.querySelector("#contact-form");
const formAlert = document.querySelector("#form-alert");
const submitButton = contactForm?.querySelector(".form-submit");

const showAlert = (message, type) => {
    if (!formAlert) return;

    formAlert.textContent = message;
    formAlert.className = `form-alert ${type}`;
    formAlert.hidden = false;
};

const clearAlert = () => {
    if (!formAlert) return;

    formAlert.textContent = "";
    formAlert.className = "form-alert";
    formAlert.hidden = true;
};

const clearFieldErrors = () => {
    contactForm?.querySelectorAll(".is-invalid").forEach((field) => {
        field.classList.remove("is-invalid");
    });

    contactForm?.querySelectorAll(".field-error").forEach((error) => {
        error.textContent = "";
    });
};

const setFieldError = (field, message) => {
    field.classList.add("is-invalid");

    const fieldContainer = field.closest(".form-field");
    const errorElement = fieldContainer?.querySelector(".field-error");

    if (errorElement) {
        errorElement.textContent = message;
    }
};

const validateForm = () => {
    if (!contactForm) return false;

    clearFieldErrors();

    const nombre = contactForm.elements.namedItem("nombre");
    const correo = contactForm.elements.namedItem("correo");
    const mensaje = contactForm.elements.namedItem("mensaje");
    const privacidad = contactForm.elements.namedItem("privacidad");

    let isValid = true;

    if (nombre instanceof HTMLInputElement && nombre.value.trim().length < 2) {
        setFieldError(nombre, "Ingresa un nombre válido.");
        isValid = false;
    }

    if (
        correo instanceof HTMLInputElement &&
        !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo.value.trim())
    ) {
        setFieldError(correo, "Ingresa un correo electrónico válido.");
        isValid = false;
    }

    if (
        mensaje instanceof HTMLTextAreaElement &&
        mensaje.value.trim().length < 10
    ) {
        setFieldError(mensaje, "El mensaje debe tener al menos 10 caracteres.");
        isValid = false;
    }

    if (
        privacidad instanceof HTMLInputElement &&
        !privacidad.checked
    ) {
        showAlert(
            "Debes aceptar el uso de tus datos para enviar la solicitud.",
            "error"
        );

        isValid = false;
    }

    return isValid;
};

contactForm?.addEventListener("submit", async (event) => {
    event.preventDefault();

    clearAlert();

    if (!validateForm()) return;

    const originalButtonText = submitButton?.textContent || "Enviar mensaje";

    if (submitButton instanceof HTMLButtonElement) {
        submitButton.disabled = true;
        submitButton.textContent = "Enviando...";
    }

    try {
        const response = await fetch(contactForm.action, {
            method: "POST",
            body: new FormData(contactForm),
            headers: {
                Accept: "application/json",
            },
        });

        const result = await response.json().catch(() => null);

        if (!response.ok || !result?.success) {
            throw new Error(
                result?.message || "No fue posible enviar el mensaje."
            );
        }

        contactForm.reset();
        clearFieldErrors();

        showAlert(
            result.message || "Mensaje enviado correctamente. Pronto te contactaremos.",
            "success"
        );
    } catch (error) {
        showAlert(
            error instanceof Error
                ? error.message
                : "Ocurrió un error al enviar el mensaje.",
            "error"
        );
    } finally {
        if (submitButton instanceof HTMLButtonElement) {
            submitButton.disabled = false;
            submitButton.textContent = originalButtonText;
        }
    }
});