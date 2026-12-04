import * as React from "react";
import { Head, Link, usePage } from "@inertiajs/react";
import {
    ActivityIcon,
    AlertCircleIcon,
    ArrowRightIcon,
    CalendarIcon,
    CheckCircle2Icon,
    ClockIcon,
    CpuIcon,
    HeartPulseIcon,
    MapPinIcon,
    PhoneIcon,
    ShieldCheckIcon,
    SmileIcon,
    StarIcon,
    StethoscopeIcon,
} from "lucide-react";

import { BrandLogo } from "@/components/brand-logo";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import { cn } from "@/lib/utils";
import type { Appointment } from "@/types/appointment";
import type { DoctorProfile } from "@/types/auth";

const DEFAULT_DOCTORS: DoctorProfile[] = [
    {
        id: 1,
        name: "Dr. Eddie Lake",
        specialty: "Dental Implants & Cosmetic",
        consultation_fee: 1500,
        room: "Room 101",
        email: "eddie.lake@smarttechclinic.com",
        is_active: true,
    },
    {
        id: 2,
        name: "Dr. Jamik Tashpulatov",
        specialty: "Orthodontics & Clear Aligners",
        consultation_fee: 2000,
        room: "Room 102",
        email: "jamik.tashpulatov@smarttechclinic.com",
        is_active: true,
    },
    {
        id: 3,
        name: "Dr. Emily Whalen",
        specialty: "Cardiology Checkup & ECG",
        consultation_fee: 1800,
        room: "Room 201",
        email: "emily.whalen@smarttechclinic.com",
        is_active: true,
    },
    {
        id: 4,
        name: "Dr. Sarah Jenkins",
        specialty: "General & Preventative Care",
        consultation_fee: 1200,
        room: "Room 103",
        email: "sarah.jenkins@smarttechclinic.com",
        is_active: true,
    },
];

function getDoctorInitials(name: string): string {
    const clean = name.replace(/^Dr\.?\s+/i, "").trim();
    const parts = clean.split(/\s+/);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return clean.slice(0, 2).toUpperCase();
}

const ALL_TIME_SLOTS = [
    { time: "09:00 AM", period: "Morning" },
    { time: "09:30 AM", period: "Morning" },
    { time: "10:00 AM", period: "Morning" },
    { time: "11:00 AM", period: "Late Morning" },
    { time: "11:30 AM", period: "Late Morning" },
    { time: "01:30 PM", period: "Afternoon" },
    { time: "02:00 PM", period: "Afternoon" },
    { time: "02:15 PM", period: "Afternoon" },
    { time: "03:00 PM", period: "Afternoon" },
    { time: "03:45 PM", period: "Late Afternoon" },
    { time: "04:00 PM", period: "Late Afternoon" },
    { time: "04:15 PM", period: "Late Afternoon" },
    { time: "05:30 PM", period: "Evening" },
];

const SERVICES = [
    {
        title: "Cardiology & ECG",
        description:
            "Resting ECG, echocardiogram screening, and long-term blood pressure management.",
        doctor: "Dr. Emily Whalen",
        icon: HeartPulseIcon,
        tag: "Heart & vascular",
    },
    {
        title: "Orthodontics & Aligners",
        description:
            "3D intraoral smile scans, clear aligner planning, and bite alignment follow-ups.",
        doctor: "Dr. Jamik Tashpulatov",
        icon: SmileIcon,
        tag: "Dental alignment",
    },
    {
        title: "Dental Implants & Surgery",
        description:
            "CBCT 3D dental mapping, single-tooth restoration, and minimally invasive oral surgery.",
        doctor: "Dr. Eddie Lake",
        icon: ActivityIcon,
        tag: "Oral surgery",
    },
    {
        title: "General & Family Medicine",
        description:
            "Annual physical exams, blood biomarker panels, and preventative health consultations.",
        doctor: "Dr. Sarah Jenkins",
        icon: StethoscopeIcon,
        tag: "Primary care",
    },
    {
        title: "Neurology & Diagnostics",
        description:
            "Neurological evaluations, migraine care plans, and diagnostic lab coordination.",
        doctor: "Dr. Emily Whalen",
        icon: CpuIcon,
        tag: "Diagnostics",
    },
    {
        title: "Pediatrics & Child Wellness",
        description:
            "Routine child checkups, growth milestones, and same-day acute symptom visits.",
        doctor: "Dr. Sarah Jenkins",
        icon: ShieldCheckIcon,
        tag: "Child health",
    },
];

const CLINIC_FACILITIES = [
    {
        title: "Diagnostic & Imaging Suite",
        category: "Diagnostics",
        image: "/images/clinic/diagnostic-suite.jpg",
        description:
            "On-site ECG telemetry, blood sample collection, and digital imaging with same-day report review.",
    },
    {
        title: "Private Consultation Suites",
        category: "Consultations",
        image: "/images/clinic/patient-care.jpg",
        description:
            "Soundproofed exam rooms scheduled in 45-minute appointment blocks so visits stay unhurried.",
    },
    {
        title: "Dental & Implant Operatory",
        category: "Oral surgery",
        image: "/images/clinic/dental-care.jpg",
        description:
            "Equipped for 3D optical impressions, implant placement, and hospital-grade instrument sterilization.",
    },
    {
        title: "Reception & Patient Lounge",
        category: "Check-in",
        image: "/images/clinic/modern-facility.jpg",
        description:
            "Direct desk check-in designed around timed arrival windows rather than crowded waiting rooms.",
    },
];

const CLINIC_HIGHLIGHTS = [
    {
        label: "Direct scheduling",
        detail: "Book open slots with your chosen doctor",
    },
    {
        label: "45-minute windows",
        detail: "Structured consultation blocks without rush",
    },
    {
        label: "Calendar invites",
        detail: "Google and Apple (.ics) confirmation on approval",
    },
    {
        label: "On-site diagnostics",
        detail: "ECG, dental 3D scans, and blood panels in one building",
    },
];

const TESTIMONIALS = [
    {
        name: "David Sterling",
        service: "Cardiology Consultation",
        rating: 5,
        text: "Booking online took less than a minute and went straight into my calendar once confirmed. Dr. Emily walked me through every line of my ECG report.",
        date: "2 days ago",
    },
    {
        name: "Elena Rostova",
        service: "Orthodontics & Aligners",
        rating: 5,
        text: "I walked in at my exact appointment time with no lobby wait. Dr. Jamik reviewed the 3D scan and clear aligner timeline clearly.",
        date: "Last week",
    },
    {
        name: "Marcus Vance",
        service: "General Checkup",
        rating: 5,
        text: "Quiet rooms, punctual schedule, and automated calendar reminders before the visit. Everything ran on time.",
        date: "2 weeks ago",
    },
];

function getLocalDateString(offsetDays = 0): string {
    const d = new Date();
    d.setDate(d.getDate() + offsetDays);
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, "0");
    const day = String(d.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
}

function parseSlotTime(timeStr: string, dateStr: string): Date | null {
    if (!timeStr || !dateStr) return null;
    try {
        const parts = timeStr.trim().match(/(\d+):(\d+)\s*(AM|PM)/i);
        if (!parts) return null;
        let hours = parseInt(parts[1], 10);
        const minutes = parseInt(parts[2], 10);
        const modifier = parts[3].toUpperCase();
        if (modifier === "PM" && hours < 12) hours += 12;
        if (modifier === "AM" && hours === 12) hours = 0;

        const [y, m, d] = dateStr.split("-").map(Number);
        return new Date(y, m - 1, d, hours, minutes, 0, 0);
    } catch {
        return null;
    }
}

function isSlotPast(timeStr: string, dateStr: string): boolean {
    const today = getLocalDateString(0);
    if (dateStr !== today) return false;
    const slotDate = parseSlotTime(timeStr, dateStr);
    if (!slotDate) return false;
    return slotDate.getTime() < Date.now();
}

interface BookedSlot {
    id: number;
    doctor: string;
    date: string;
    time: string;
    status: string;
}

interface WelcomeProps {
    doctors?: DoctorProfile[];
    bookedSlots?: BookedSlot[];
}

export default function Welcome({
    doctors = [],
    bookedSlots = [],
}: WelcomeProps) {
    const { auth } = usePage().props as unknown as {
        auth?: { user?: unknown };
    };

    const clinicDoctors = React.useMemo(() => {
        if (doctors && doctors.length > 0) {
            return doctors;
        }
        return DEFAULT_DOCTORS;
    }, [doctors]);

    const doctorList = clinicDoctors;
    const defaultDoctor = doctorList[0]?.name || "Dr. Eddie Lake";
    const defaultService =
        doctorList[0]?.specialty || "Dental Implants & Cosmetic";

    const [bookingData, setBookingData] = React.useState({
        patientName: "",
        phone: "",
        email: "",
        service: defaultService,
        doctor: defaultDoctor,
        date: getLocalDateString(0),
        timeSlot: "09:00 AM",
        notes: "",
    });

    const [formError, setFormError] = React.useState<string | null>(null);
    const [isSubmitting, setIsSubmitting] = React.useState(false);
    const [formSubmitted, setFormSubmitted] = React.useState(false);
    const [isScrolledPastHero, setIsScrolledPastHero] = React.useState(false);

    const nameInputRef = React.useRef<HTMLInputElement>(null);
    const phoneInputRef = React.useRef<HTMLInputElement>(null);
    const emailInputRef = React.useRef<HTMLInputElement>(null);
    const dateInputRef = React.useRef<HTMLInputElement>(null);

    React.useEffect(() => {
        const handleScroll = () => {
            const heroEl = document.getElementById("hero-section");
            if (heroEl) {
                const rect = heroEl.getBoundingClientRect();
                setIsScrolledPastHero(rect.bottom <= 64);
            } else {
                setIsScrolledPastHero(window.scrollY > 450);
            }
        };

        window.addEventListener("scroll", handleScroll, { passive: true });
        handleScroll();
        return () => window.removeEventListener("scroll", handleScroll);
    }, []);

    const getBookedInfo = React.useCallback(
        (timeStr: string, doctorName: string, dateStr: string) => {
            const match = bookedSlots.find((b) => {
                const sameDoc =
                    b.doctor.trim().toLowerCase() ===
                    doctorName.trim().toLowerCase();
                const bDate =
                    b.date === "Today"
                        ? getLocalDateString(0)
                        : b.date === "Tomorrow"
                          ? getLocalDateString(1)
                          : b.date;
                const reqDate =
                    dateStr === "Today"
                        ? getLocalDateString(0)
                        : dateStr === "Tomorrow"
                          ? getLocalDateString(1)
                          : dateStr;
                const sameDate = bDate === reqDate;
                const sameTime =
                    b.time.trim().toLowerCase() ===
                    timeStr.trim().toLowerCase();
                return sameDoc && sameDate && sameTime;
            });

            return {
                isBooked: !!match,
                status: match?.status || null,
            };
        },
        [bookedSlots],
    );

    const openSlotCount = React.useMemo(
        () =>
            ALL_TIME_SLOTS.filter(
                (s) =>
                    !isSlotPast(s.time, bookingData.date) &&
                    !getBookedInfo(s.time, bookingData.doctor, bookingData.date)
                        .isBooked,
            ).length,
        [bookingData.date, bookingData.doctor, getBookedInfo],
    );

    // Ensure selected time slot defaults to an open slot when switching date/doctor
    React.useEffect(() => {
        const currentIsUnavailable =
            isSlotPast(bookingData.timeSlot, bookingData.date) ||
            getBookedInfo(
                bookingData.timeSlot,
                bookingData.doctor,
                bookingData.date,
            ).isBooked;

        if (currentIsUnavailable) {
            const firstOpen = ALL_TIME_SLOTS.find(
                (s) =>
                    !isSlotPast(s.time, bookingData.date) &&
                    !getBookedInfo(s.time, bookingData.doctor, bookingData.date)
                        .isBooked,
            );
            if (firstOpen) {
                setBookingData((prev) => ({
                    ...prev,
                    timeSlot: firstOpen.time,
                }));
            }
        }
    }, [bookingData.date, bookingData.doctor, bookingData.timeSlot, getBookedInfo]);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setFormError(null);

        if (!bookingData.patientName.trim()) {
            setFormError("Enter your full name to request an appointment.");
            nameInputRef.current?.focus();
            return;
        }

        if (!bookingData.phone.trim()) {
            setFormError("Enter a phone number so clinic staff can reach you.");
            phoneInputRef.current?.focus();
            return;
        }

        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (
            !bookingData.email.trim() ||
            !emailRegex.test(bookingData.email.trim())
        ) {
            setFormError(
                "Enter a valid email address for your calendar confirmation.",
            );
            emailInputRef.current?.focus();
            return;
        }

        if (!bookingData.date) {
            setFormError("Select a preferred consultation date.");
            dateInputRef.current?.focus();
            return;
        }

        if (!bookingData.timeSlot) {
            setFormError("Select an available consultation time slot.");
            return;
        }

        if (isSlotPast(bookingData.timeSlot, bookingData.date)) {
            setFormError(
                `The ${bookingData.timeSlot} slot has passed for today. Choose an upcoming slot.`,
            );
            return;
        }

        const bookedCheck = getBookedInfo(
            bookingData.timeSlot,
            bookingData.doctor,
            bookingData.date,
        );
        if (bookedCheck.isBooked) {
            setFormError(
                `${bookingData.timeSlot} is already booked with ${bookingData.doctor} on this date. Pick another slot.`,
            );
            return;
        }

        setIsSubmitting(true);

        const dateFormatted =
            bookingData.date === getLocalDateString(0)
                ? "Today"
                : bookingData.date === getLocalDateString(1)
                  ? "Tomorrow"
                  : bookingData.date;

        const newBooking: Appointment = {
            id: Date.now(),
            patientName: bookingData.patientName.trim(),
            patientEmail: bookingData.email.trim(),
            patientPhone: bookingData.phone.trim(),
            service: bookingData.service,
            doctor: bookingData.doctor,
            date: dateFormatted,
            time: bookingData.timeSlot,
            dateTimeFormatted: `${dateFormatted} at ${bookingData.timeSlot}`,
            status: "Pending",
            type: "Initial Consultation",
            room: "Consultation Suite 1",
            duration: "45 mins",
            notes:
                bookingData.notes.trim() ||
                "Booked online via Smart Tech Medical client portal.",
            source: "Website Booking",
            requestedAt: "Just now",
        };

        try {
            const response = await fetch("/api/appointments", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                },
                body: JSON.stringify({
                    patientName: newBooking.patientName,
                    patientEmail: newBooking.patientEmail,
                    patientPhone: newBooking.patientPhone,
                    service: newBooking.service,
                    doctor: newBooking.doctor,
                    date: newBooking.date,
                    time: newBooking.time,
                    notes: newBooking.notes,
                    source: "Website Booking",
                }),
            });

            if (!response.ok) {
                throw new Error("Booking request could not be completed.");
            }
        } catch (error) {
            console.error("Failed to save booking to database", error);
        }

        try {
            const stored = localStorage.getItem("medi_pending_appointments");
            const existingList: Appointment[] = stored
                ? JSON.parse(stored)
                : [];
            const updated = [newBooking, ...existingList];
            localStorage.setItem(
                "medi_pending_appointments",
                JSON.stringify(updated),
            );
            window.dispatchEvent(new Event("medi_appointments_updated"));
        } catch (error) {
            console.error("Failed to save booking to localStorage", error);
        }

        setIsSubmitting(false);
        setFormSubmitted(true);
    };

    const todayStr = getLocalDateString(0);
    const tomorrowStr = getLocalDateString(1);

    return (
        <>
            <Head title="Smart Tech Medical Clinic | Specialist Appointments" />

            <div className="min-h-screen bg-background text-foreground flex flex-col font-sans selection:bg-[#0369a1] selection:text-white">
                {/* Fixed Navigation Bar: Transparent over Hero, Blurred on Scroll */}
                <header
                    className={cn(
                        "fixed top-0 left-0 right-0 z-50 w-full transition-[background-color,border-color,color,backdrop-filter] duration-200 ease-[cubic-bezier(0.22,1,0.36,1)]",
                        isScrolledPastHero
                            ? "bg-background/85 backdrop-blur-xl border-b border-border/80 text-foreground"
                            : "bg-transparent border-b border-transparent text-[#eef0f5]",
                    )}
                >
                    <div className="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
                        <Link
                            href="/"
                            className="inline-flex items-center focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#0369a1] rounded-md"
                        >
                            <BrandLogo
                                size="md"
                                variant={isScrolledPastHero ? "auto" : "light"}
                            />
                        </Link>

                        <nav
                            aria-label="Primary navigation"
                            className={cn(
                                "hidden lg:flex items-center gap-6 text-sm font-normal transition-colors duration-150 ease-[cubic-bezier(0.22,1,0.36,1)]",
                                isScrolledPastHero
                                    ? "text-muted-foreground"
                                    : "text-[#a3a9b8]",
                            )}
                        >
                            <a
                                href="#facilities"
                                className={cn(
                                    "transition-colors duration-150",
                                    isScrolledPastHero
                                        ? "hover:text-foreground"
                                        : "hover:text-[#eef0f5]",
                                )}
                            >
                                Facilities
                            </a>
                            <a
                                href="#services"
                                className={cn(
                                    "transition-colors duration-150",
                                    isScrolledPastHero
                                        ? "hover:text-foreground"
                                        : "hover:text-[#eef0f5]",
                                )}
                            >
                                Services
                            </a>
                            <a
                                href="#specialists"
                                className={cn(
                                    "transition-colors duration-150",
                                    isScrolledPastHero
                                        ? "hover:text-foreground"
                                        : "hover:text-[#eef0f5]",
                                )}
                            >
                                Specialists
                            </a>
                            <a
                                href="#reviews"
                                className={cn(
                                    "transition-colors duration-150",
                                    isScrolledPastHero
                                        ? "hover:text-foreground"
                                        : "hover:text-[#eef0f5]",
                                )}
                            >
                                Patient feedback
                            </a>
                            <a
                                href="#contact"
                                className={cn(
                                    "transition-colors duration-150",
                                    isScrolledPastHero
                                        ? "hover:text-foreground"
                                        : "hover:text-[#eef0f5]",
                                )}
                            >
                                Hours & location
                            </a>
                        </nav>

                        <div className="flex items-center gap-4">
                            <Link
                                href={auth?.user ? "/dashboard" : "/login"}
                                prefetch
                                className={cn(
                                    "hidden sm:inline-flex text-sm font-normal transition-colors duration-150 px-2 py-1 rounded-md",
                                    isScrolledPastHero
                                        ? "text-muted-foreground hover:text-foreground"
                                        : "text-[#a3a9b8] hover:text-[#eef0f5]",
                                )}
                            >
                                Staff portal
                            </Link>
                            <Button
                                size="sm"
                                render={<a href="#booking" />}
                                className={cn(
                                    "h-9 px-4 rounded-lg text-sm font-medium border-0 cursor-pointer transition-colors duration-150 ease-[cubic-bezier(0.22,1,0.36,1)] active:scale-[0.98]",
                                    isScrolledPastHero
                                        ? "bg-[#0369a1] hover:bg-[#075985] text-white"
                                        : "bg-[#eef0f5] hover:bg-white text-[#0b0d14]",
                                )}
                            >
                                Book appointment
                            </Button>
                        </div>
                    </div>
                </header>

                {/* Hero Section: Asymmetric Split — Clinic Overview + Live Consultation Booking */}
                <section
                    id="hero-section"
                    className="bg-[#0b0d14] text-[#eef0f5] border-b border-white/[0.08] pt-24 sm:pt-28 pb-16 sm:pb-20"
                >
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div className="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-start">
                            {/* Left Column: Clinic Narrative + Single Primary Photograph */}
                            <div className="lg:col-span-6 flex flex-col gap-6 pt-2">
                                <div className="flex items-center gap-2 text-xs text-[#a3a9b8]">
                                    <span className="size-1.5 rounded-full bg-emerald-400" />
                                    <span>
                                        Same-day appointments at Suite 400
                                    </span>
                                </div>

                                <h1 className="text-4xl sm:text-5xl font-medium tracking-[-0.025em] text-[#eef0f5] leading-[1.06]">
                                    Outpatient care, booked directly with your
                                    doctor
                                </h1>

                                <p className="text-base sm:text-lg font-normal text-[#a3a9b8] leading-relaxed max-w-xl">
                                    Select a clinical department, specialist,
                                    and open consultation window online. Staff
                                    verify your request and send a calendar
                                    invite for your visit.
                                </p>

                                <div className="flex flex-wrap items-center gap-3 pt-1">
                                    <Button
                                        size="lg"
                                        render={<a href="#booking" />}
                                        className="h-11 px-5 rounded-lg bg-[#0369a1] hover:bg-[#075985] text-white text-sm font-medium border-0 transition-colors duration-150 active:scale-[0.98]"
                                    >
                                        Choose a time slot
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="lg"
                                        render={<a href="#specialists" />}
                                        className="h-11 px-5 rounded-lg bg-[#1a1e28] hover:bg-[#232836] text-[#eef0f5] border-white/[0.1] text-sm font-normal transition-colors duration-150"
                                    >
                                        View specialists
                                    </Button>
                                </div>

                                {/* Single Framed Clinic Moment */}
                                <figure className="mt-4 overflow-hidden rounded-2xl border border-white/[0.08] bg-[#11141c]">
                                    <div className="aspect-[16/10] w-full overflow-hidden bg-[#11141c]">
                                        <img
                                            src="/images/clinic/doctor-consultation.jpg"
                                            alt="Specialist speaking directly with a patient inside a Smart Tech consultation suite"
                                            fetchPriority="high"
                                            className="size-full object-cover object-top"
                                        />
                                    </div>
                                    <figcaption className="flex items-center justify-between gap-4 px-5 py-3.5 border-t border-white/[0.08] text-xs text-[#a3a9b8]">
                                        <span>
                                            Dedicated 45-minute consultation
                                            suites
                                        </span>
                                        <span className="font-mono text-[#7a8296] tabular-nums">
                                            Mon–Sat · 09:00–17:30
                                        </span>
                                    </figcaption>
                                </figure>
                            </div>

                            {/* Right Column: Live Appointment Booking Sheet */}
                            <div className="lg:col-span-6 w-full" id="booking">
                                <div className="rounded-2xl border border-white/[0.1] bg-card text-card-foreground p-6 sm:p-8 shadow-[0_16px_40px_rgba(0,0,0,0.32)]">
                                    {formSubmitted ? (
                                        <div
                                            role="status"
                                            aria-live="polite"
                                            className="flex flex-col items-start text-left py-4 gap-5"
                                        >
                                            <div className="flex items-center gap-3">
                                                <div className="flex size-10 items-center justify-center rounded-lg bg-emerald-600/10 text-emerald-700 dark:text-emerald-400 border border-emerald-600/20">
                                                    <CheckCircle2Icon
                                                        className="size-4"
                                                        strokeWidth={1.5}
                                                    />
                                                </div>
                                                <div>
                                                    <h2 className="text-xl font-medium text-foreground">
                                                        Consultation request
                                                        received
                                                    </h2>
                                                    <p className="text-sm text-muted-foreground">
                                                        Awaiting confirmation
                                                        from clinic reception
                                                    </p>
                                                </div>
                                            </div>

                                            <p className="text-sm text-muted-foreground leading-relaxed">
                                                Thank you,{" "}
                                                <span className="font-medium text-foreground">
                                                    {bookingData.patientName}
                                                </span>
                                                . Your request for{" "}
                                                <span className="font-medium text-foreground">
                                                    {bookingData.service}
                                                </span>{" "}
                                                has been queued for review.
                                            </p>

                                            <div className="w-full rounded-xl bg-muted/50 p-4 border border-border text-sm space-y-2.5">
                                                <div className="flex justify-between gap-4">
                                                    <span className="text-muted-foreground">
                                                        Status
                                                    </span>
                                                    <span className="inline-flex items-center gap-1.5 font-medium text-foreground">
                                                        <span className="size-1.5 rounded-full bg-amber-500" />
                                                        Pending verification
                                                    </span>
                                                </div>
                                                <div className="flex justify-between gap-4">
                                                    <span className="text-muted-foreground">
                                                        Specialist
                                                    </span>
                                                    <span className="font-medium text-foreground">
                                                        {bookingData.doctor}
                                                    </span>
                                                </div>
                                                <div className="flex justify-between gap-4">
                                                    <span className="text-muted-foreground">
                                                        Requested slot
                                                    </span>
                                                    <span className="font-medium text-foreground tabular-nums">
                                                        {bookingData.date} ·{" "}
                                                        {bookingData.timeSlot}
                                                    </span>
                                                </div>
                                                <div className="flex justify-between gap-4">
                                                    <span className="text-muted-foreground">
                                                        Confirmation email
                                                    </span>
                                                    <span className="font-medium text-foreground">
                                                        {bookingData.email}
                                                    </span>
                                                </div>
                                            </div>

                                            <div className="rounded-lg bg-muted/40 border border-border p-3.5 text-xs text-muted-foreground w-full flex items-start gap-2.5 leading-relaxed">
                                                <CalendarIcon
                                                    className="size-4 shrink-0 mt-0.5 text-muted-foreground"
                                                    strokeWidth={1.5}
                                                />
                                                <span>
                                                    Once confirmed by clinic
                                                    staff, a calendar invite
                                                    for Google Calendar and
                                                    Apple Calendar (.ics) will
                                                    be sent to{" "}
                                                    <span className="font-medium text-foreground">
                                                        {bookingData.email}
                                                    </span>
                                                    .
                                                </span>
                                            </div>

                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() => {
                                                    setFormSubmitted(false);
                                                    setFormError(null);
                                                    setBookingData((prev) => ({
                                                        ...prev,
                                                        patientName: "",
                                                        phone: "",
                                                        email: "",
                                                        notes: "",
                                                    }));
                                                }}
                                                className="w-full h-10 rounded-lg text-sm font-medium cursor-pointer"
                                            >
                                                Book another consultation
                                            </Button>
                                        </div>
                                    ) : (
                                        <form
                                            action="/api/appointments"
                                            method="POST"
                                            aria-labelledby="booking-heading"
                                            onSubmit={handleSubmit}
                                            noValidate
                                            className="flex flex-col gap-5"
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-4">
                                                <div>
                                                    <h2
                                                        id="booking-heading"
                                                        className="text-xl font-medium tracking-[-0.015em] text-foreground"
                                                    >
                                                        Schedule a consultation
                                                    </h2>
                                                    <p className="text-sm text-muted-foreground mt-1">
                                                        Select your specialist
                                                        and an available window
                                                    </p>
                                                </div>
                                                <div className="inline-flex items-center gap-1.5 text-xs text-muted-foreground pt-1 tabular-nums">
                                                    <span className="size-1.5 rounded-full bg-emerald-600" />
                                                    <span>
                                                        {openSlotCount} slots
                                                        open
                                                    </span>
                                                </div>
                                            </div>

                                            {formError && (
                                                <div
                                                    role="alert"
                                                    aria-live="polite"
                                                    className="flex items-start gap-2.5 rounded-lg border border-destructive/30 bg-destructive/10 px-3.5 py-2.5 text-xs text-destructive"
                                                >
                                                    <AlertCircleIcon
                                                        className="size-4 shrink-0 mt-0.5"
                                                        strokeWidth={1.5}
                                                    />
                                                    <span>{formError}</span>
                                                </div>
                                            )}

                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                                <div className="flex flex-col gap-2">
                                                    <Label
                                                        htmlFor="patientName"
                                                        className="text-xs font-medium text-foreground"
                                                    >
                                                        Full name{" "}
                                                        <span
                                                            aria-hidden="true"
                                                            className="text-destructive"
                                                        >
                                                            *
                                                        </span>
                                                    </Label>
                                                    <Input
                                                        ref={nameInputRef}
                                                        id="patientName"
                                                        name="patientName"
                                                        type="text"
                                                        required
                                                        autoComplete="name"
                                                        enterKeyHint="next"
                                                        placeholder="Sarah Connor"
                                                        value={
                                                            bookingData.patientName
                                                        }
                                                        onChange={(e) => {
                                                            if (formError)
                                                                setFormError(
                                                                    null,
                                                                );
                                                            setBookingData({
                                                                ...bookingData,
                                                                patientName:
                                                                    e.target
                                                                        .value,
                                                            });
                                                        }}
                                                        className="text-sm h-10 rounded-lg focus-visible:ring-[#0369a1]"
                                                    />
                                                </div>

                                                <div className="flex flex-col gap-2">
                                                    <Label
                                                        htmlFor="phone"
                                                        className="text-xs font-medium text-foreground"
                                                    >
                                                        Phone number{" "}
                                                        <span
                                                            aria-hidden="true"
                                                            className="text-destructive"
                                                        >
                                                            *
                                                        </span>
                                                    </Label>
                                                    <Input
                                                        ref={phoneInputRef}
                                                        id="phone"
                                                        name="patientPhone"
                                                        type="tel"
                                                        inputMode="tel"
                                                        required
                                                        autoComplete="tel"
                                                        enterKeyHint="next"
                                                        placeholder="+1 555 234 5678"
                                                        value={
                                                            bookingData.phone
                                                        }
                                                        onChange={(e) => {
                                                            if (formError)
                                                                setFormError(
                                                                    null,
                                                                );
                                                            setBookingData({
                                                                ...bookingData,
                                                                phone: e.target
                                                                    .value,
                                                            });
                                                        }}
                                                        className="text-sm h-10 rounded-lg tabular-nums focus-visible:ring-[#0369a1]"
                                                    />
                                                </div>
                                            </div>

                                            <div className="flex flex-col gap-2">
                                                <div className="flex items-center justify-between gap-2">
                                                    <Label
                                                        htmlFor="email"
                                                        className="text-xs font-medium text-foreground"
                                                    >
                                                        Email address{" "}
                                                        <span
                                                            aria-hidden="true"
                                                            className="text-destructive"
                                                        >
                                                            *
                                                        </span>
                                                    </Label>
                                                    <span className="text-xs text-muted-foreground">
                                                        Used for calendar
                                                        confirmation
                                                    </span>
                                                </div>
                                                <Input
                                                    ref={emailInputRef}
                                                    id="email"
                                                    name="patientEmail"
                                                    type="email"
                                                    required
                                                    autoComplete="email"
                                                    autoCorrect="off"
                                                    autoCapitalize="none"
                                                    spellCheck={false}
                                                    enterKeyHint="next"
                                                    placeholder="sarah@example.com"
                                                    value={bookingData.email}
                                                    onChange={(e) => {
                                                        if (formError)
                                                            setFormError(null);
                                                        setBookingData({
                                                            ...bookingData,
                                                            email: e.target
                                                                .value,
                                                        });
                                                    }}
                                                    className="text-sm h-10 rounded-lg focus-visible:ring-[#0369a1]"
                                                />
                                            </div>

                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                                <div className="flex flex-col gap-2">
                                                    <Label
                                                        htmlFor="service-select"
                                                        className="text-xs font-medium text-foreground"
                                                    >
                                                        Department or service{" "}
                                                        <span
                                                            aria-hidden="true"
                                                            className="text-destructive"
                                                        >
                                                            *
                                                        </span>
                                                    </Label>
                                                    <Select
                                                        name="service"
                                                        value={
                                                            bookingData.service
                                                        }
                                                        onValueChange={(
                                                            val,
                                                        ) => {
                                                            if (val) {
                                                                const matchingDoctor =
                                                                    doctorList.find(
                                                                        (d) =>
                                                                            d.specialty ===
                                                                            val,
                                                                    );
                                                                setBookingData({
                                                                    ...bookingData,
                                                                    service:
                                                                        val,
                                                                    doctor: matchingDoctor
                                                                        ? matchingDoctor.name
                                                                        : bookingData.doctor,
                                                                });
                                                            }
                                                        }}
                                                    >
                                                        <SelectTrigger
                                                            id="service-select"
                                                            className="w-full text-sm h-10 rounded-lg"
                                                        >
                                                            <SelectValue placeholder="Select clinical department" />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectGroup>
                                                                {SERVICES.map(
                                                                    (s) => (
                                                                        <SelectItem
                                                                            key={
                                                                                s.title
                                                                            }
                                                                            value={
                                                                                s.title
                                                                            }
                                                                        >
                                                                            {
                                                                                s.title
                                                                            }
                                                                        </SelectItem>
                                                                    ),
                                                                )}
                                                                {doctorList.map(
                                                                    (d) => {
                                                                        if (
                                                                            !d.specialty ||
                                                                            SERVICES.some(
                                                                                (
                                                                                    s,
                                                                                ) =>
                                                                                    s.title ===
                                                                                    d.specialty,
                                                                            )
                                                                        )
                                                                            return null;
                                                                        return (
                                                                            <SelectItem
                                                                                key={
                                                                                    d.specialty
                                                                                }
                                                                                value={
                                                                                    d.specialty
                                                                                }
                                                                            >
                                                                                {
                                                                                    d.specialty
                                                                                }
                                                                            </SelectItem>
                                                                        );
                                                                    },
                                                                )}
                                                            </SelectGroup>
                                                        </SelectContent>
                                                    </Select>
                                                </div>

                                                <div className="flex flex-col gap-2">
                                                    <Label
                                                        htmlFor="doctor-select"
                                                        className="text-xs font-medium text-foreground"
                                                    >
                                                        Specialist{" "}
                                                        <span
                                                            aria-hidden="true"
                                                            className="text-destructive"
                                                        >
                                                            *
                                                        </span>
                                                    </Label>
                                                    <Select
                                                        name="doctor"
                                                        value={
                                                            bookingData.doctor
                                                        }
                                                        onValueChange={(
                                                            val,
                                                        ) => {
                                                            if (val) {
                                                                const chosenDoctor =
                                                                    doctorList.find(
                                                                        (d) =>
                                                                            d.name ===
                                                                            val,
                                                                    );
                                                                setBookingData({
                                                                    ...bookingData,
                                                                    doctor: val,
                                                                    service:
                                                                        chosenDoctor?.specialty ||
                                                                        bookingData.service,
                                                                });
                                                            }
                                                        }}
                                                    >
                                                        <SelectTrigger
                                                            id="doctor-select"
                                                            className="w-full text-sm h-10 rounded-lg"
                                                        >
                                                            <SelectValue placeholder="Select specialist" />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectGroup>
                                                                {doctorList.map(
                                                                    (doc) => (
                                                                        <SelectItem
                                                                            key={
                                                                                doc.name
                                                                            }
                                                                            value={
                                                                                doc.name
                                                                            }
                                                                        >
                                                                            {
                                                                                doc.name
                                                                            }
                                                                        </SelectItem>
                                                                    ),
                                                                )}
                                                            </SelectGroup>
                                                        </SelectContent>
                                                    </Select>
                                                </div>
                                            </div>

                                            <div className="flex flex-col gap-2">
                                                <div className="flex items-center justify-between gap-2">
                                                    <Label
                                                        htmlFor="date"
                                                        className="text-xs font-medium text-foreground"
                                                    >
                                                        Preferred date{" "}
                                                        <span
                                                            aria-hidden="true"
                                                            className="text-destructive"
                                                        >
                                                            *
                                                        </span>
                                                    </Label>
                                                    <div className="flex items-center gap-2 text-xs">
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setBookingData({
                                                                    ...bookingData,
                                                                    date: todayStr,
                                                                })
                                                            }
                                                            className={cn(
                                                                "px-2 py-0.5 rounded-md transition-colors duration-150 cursor-pointer",
                                                                bookingData.date ===
                                                                    todayStr
                                                                    ? "bg-[#0369a1]/10 text-[#0369a1] dark:text-sky-400 font-medium"
                                                                    : "text-muted-foreground hover:text-foreground",
                                                            )}
                                                        >
                                                            Today
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setBookingData({
                                                                    ...bookingData,
                                                                    date: tomorrowStr,
                                                                })
                                                            }
                                                            className={cn(
                                                                "px-2 py-0.5 rounded-md transition-colors duration-150 cursor-pointer",
                                                                bookingData.date ===
                                                                    tomorrowStr
                                                                    ? "bg-[#0369a1]/10 text-[#0369a1] dark:text-sky-400 font-medium"
                                                                    : "text-muted-foreground hover:text-foreground",
                                                            )}
                                                        >
                                                            Tomorrow
                                                        </button>
                                                    </div>
                                                </div>
                                                <Input
                                                    ref={dateInputRef}
                                                    id="date"
                                                    name="date"
                                                    type="date"
                                                    required
                                                    min={todayStr}
                                                    value={bookingData.date}
                                                    onChange={(e) => {
                                                        if (formError)
                                                            setFormError(null);
                                                        setBookingData({
                                                            ...bookingData,
                                                            date: e.target
                                                                .value,
                                                        });
                                                    }}
                                                    className="text-sm h-10 rounded-lg tabular-nums focus-visible:ring-[#0369a1]"
                                                />
                                            </div>

                                            {/* Consultation Time Slot Grid (Single Source of Truth) */}
                                            <fieldset className="flex flex-col gap-3 rounded-xl border border-border bg-muted/30 p-4">
                                                <legend className="sr-only">
                                                    Consultation times for{" "}
                                                    {bookingData.doctor}
                                                </legend>
                                                <div
                                                    aria-hidden="true"
                                                    className="flex flex-wrap items-center justify-between gap-2"
                                                >
                                                    <span className="text-xs font-medium text-foreground flex items-center gap-2">
                                                        <ClockIcon
                                                            className="size-4 text-muted-foreground"
                                                            strokeWidth={1.5}
                                                        />
                                                        <span>
                                                            Consultation times
                                                            for{" "}
                                                            {bookingData.doctor}
                                                        </span>
                                                    </span>
                                                    <span className="text-xs font-mono text-muted-foreground tabular-nums">
                                                        {openSlotCount}/
                                                        {ALL_TIME_SLOTS.length}{" "}
                                                        open
                                                    </span>
                                                </div>

                                                <div className="grid grid-cols-3 sm:grid-cols-4 gap-2">
                                                    {ALL_TIME_SLOTS.map(
                                                        (slot) => {
                                                            const booked =
                                                                getBookedInfo(
                                                                    slot.time,
                                                                    bookingData.doctor,
                                                                    bookingData.date,
                                                                );
                                                            const isPast =
                                                                isSlotPast(
                                                                    slot.time,
                                                                    bookingData.date,
                                                                );
                                                            const isBooked =
                                                                booked.isBooked;
                                                            const isUnavailable =
                                                                isBooked ||
                                                                isPast;
                                                            const isSelected =
                                                                bookingData.timeSlot ===
                                                                    slot.time &&
                                                                !isUnavailable;

                                                            return (
                                                                <button
                                                                    key={
                                                                        slot.time
                                                                    }
                                                                    type="button"
                                                                    disabled={
                                                                        isUnavailable
                                                                    }
                                                                    aria-pressed={
                                                                        isSelected
                                                                    }
                                                                    onClick={() => {
                                                                        if (
                                                                            formError
                                                                        )
                                                                            setFormError(
                                                                                null,
                                                                            );
                                                                        setBookingData(
                                                                            {
                                                                                ...bookingData,
                                                                                timeSlot:
                                                                                    slot.time,
                                                                            },
                                                                        );
                                                                    }}
                                                                    className={cn(
                                                                        "flex flex-col items-start justify-center h-12 px-3 py-1.5 rounded-lg border text-left transition-colors duration-150 ease-[cubic-bezier(0.22,1,0.36,1)]",
                                                                        isUnavailable &&
                                                                            "border-dashed border-border/70 bg-muted/30 text-muted-foreground/60 cursor-not-allowed",
                                                                        !isUnavailable &&
                                                                            isSelected &&
                                                                            "bg-[#0369a1] text-white border-[#0369a1] cursor-pointer",
                                                                        !isUnavailable &&
                                                                            !isSelected &&
                                                                            "bg-background border-border hover:bg-muted/60 hover:border-foreground/25 text-foreground cursor-pointer active:scale-[0.98]",
                                                                    )}
                                                                >
                                                                    <span
                                                                        className={cn(
                                                                            "text-xs font-medium tabular-nums leading-tight",
                                                                            isUnavailable &&
                                                                                "line-through",
                                                                        )}
                                                                    >
                                                                        {
                                                                            slot.time
                                                                        }
                                                                    </span>
                                                                    <span
                                                                        className={cn(
                                                                            "text-xs leading-tight flex items-center gap-1.5 mt-0.5",
                                                                            isSelected
                                                                                ? "text-white/90"
                                                                                : isBooked
                                                                                  ? "text-rose-600 dark:text-rose-400"
                                                                                  : isPast
                                                                                    ? "text-muted-foreground/60"
                                                                                    : "text-muted-foreground",
                                                                        )}
                                                                    >
                                                                        <span
                                                                            className={cn(
                                                                                "size-1.5 rounded-full shrink-0",
                                                                                isSelected
                                                                                    ? "bg-white"
                                                                                    : isBooked
                                                                                      ? "bg-rose-600"
                                                                                      : isPast
                                                                                        ? "bg-muted-foreground/40"
                                                                                        : "bg-emerald-600",
                                                                            )}
                                                                        />
                                                                        {isPast
                                                                            ? "Passed"
                                                                            : isBooked
                                                                              ? "Booked"
                                                                              : "Open"}
                                                                    </span>
                                                                </button>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            </fieldset>

                                            <div className="flex flex-col gap-2">
                                                <Label
                                                    htmlFor="notes"
                                                    className="text-xs font-medium text-foreground"
                                                >
                                                    Reason for visit{" "}
                                                    <span className="text-muted-foreground font-normal">
                                                        (optional)
                                                    </span>
                                                </Label>
                                                <Input
                                                    id="notes"
                                                    name="notes"
                                                    type="text"
                                                    enterKeyHint="done"
                                                    placeholder="Symptoms, checkup details, or questions"
                                                    value={bookingData.notes}
                                                    onChange={(e) =>
                                                        setBookingData({
                                                            ...bookingData,
                                                            notes: e.target
                                                                .value,
                                                        })
                                                    }
                                                    className="text-sm h-10 rounded-lg focus-visible:ring-[#0369a1]"
                                                />
                                            </div>

                                            <Button
                                                type="submit"
                                                size="lg"
                                                disabled={isSubmitting}
                                                className="w-full h-11 rounded-lg bg-[#0369a1] hover:bg-[#075985] text-white font-medium text-sm border-0 cursor-pointer transition-colors duration-150 ease-[cubic-bezier(0.22,1,0.36,1)] active:scale-[0.98]"
                                            >
                                                {isSubmitting
                                                    ? "Submitting request"
                                                    : "Request consultation"}
                                            </Button>

                                            <p className="text-center text-xs text-muted-foreground">
                                                No prepayment required. Free
                                                rescheduling via reception.
                                            </p>
                                        </form>
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {/* Clinic Operational Summary Strip */}
                <section className="border-b border-border bg-muted/30 py-8">
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                            {CLINIC_HIGHLIGHTS.map((item) => (
                                <div
                                    key={item.label}
                                    className="flex flex-col gap-1 border-l border-border pl-4"
                                >
                                    <span className="text-sm font-medium text-foreground">
                                        {item.label}
                                    </span>
                                    <span className="text-xs text-muted-foreground leading-relaxed">
                                        {item.detail}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                </section>

                {/* Clinic Facilities Gallery */}
                <section
                    id="facilities"
                    className="py-16 sm:py-20 border-b border-border bg-background"
                >
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div className="max-w-2xl mb-12">
                            <p className="text-xs font-medium text-muted-foreground mb-2">
                                Clinic facilities
                            </p>
                            <h2 className="text-2xl sm:text-3xl font-medium tracking-[-0.02em] text-foreground leading-[1.15]">
                                Spaces arranged for unhurried outpatient visits
                            </h2>
                            <p className="mt-3 text-sm sm:text-base text-muted-foreground leading-relaxed">
                                Diagnostic rooms, dental operatories, and
                                private consultation suites in one floor at
                                Suite 400.
                            </p>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                            {CLINIC_FACILITIES.map((facility) => (
                                <article
                                    key={facility.title}
                                    className="overflow-hidden rounded-2xl border border-border bg-card flex flex-col"
                                >
                                    <div className="aspect-[4/3] w-full overflow-hidden bg-muted">
                                        <img
                                            src={facility.image}
                                            alt={facility.title}
                                            loading="lazy"
                                            className="size-full object-cover"
                                        />
                                    </div>
                                    <div className="p-5 flex flex-col flex-1 justify-between gap-4">
                                        <div>
                                            <p className="text-xs text-muted-foreground mb-1">
                                                {facility.category}
                                            </p>
                                            <h3 className="font-medium text-base text-foreground leading-snug">
                                                {facility.title}
                                            </h3>
                                            <p className="text-sm text-muted-foreground mt-2 leading-relaxed">
                                                {facility.description}
                                            </p>
                                        </div>
                                        <a
                                            href="#booking"
                                            className="text-xs font-medium text-[#0369a1] dark:text-sky-400 hover:underline inline-flex items-center gap-1.5 pt-3 border-t border-border/70 w-full justify-between"
                                        >
                                            <span>Schedule visit</span>
                                            <ArrowRightIcon
                                                className="size-4"
                                                strokeWidth={1.5}
                                            />
                                        </a>
                                    </div>
                                </article>
                            ))}
                        </div>
                    </div>
                </section>

                {/* Clinical Services Section */}
                <section
                    id="services"
                    className="py-16 sm:py-20 border-b border-border bg-muted/25"
                >
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div className="max-w-2xl mb-12">
                            <p className="text-xs font-medium text-muted-foreground mb-2">
                                Clinical departments
                            </p>
                            <h2 className="text-2xl sm:text-3xl font-medium tracking-[-0.02em] text-foreground leading-[1.15]">
                                Specialties and outpatient services
                            </h2>
                            <p className="mt-3 text-sm sm:text-base text-muted-foreground leading-relaxed">
                                Select a department to pre-fill your booking
                                form with its lead physician.
                            </p>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                            {SERVICES.map((service) => {
                                const Icon = service.icon;
                                return (
                                    <div
                                        key={service.title}
                                        className="rounded-2xl border border-border bg-card p-6 flex flex-col justify-between gap-5"
                                    >
                                        <div>
                                            <div className="flex items-center justify-between gap-3 mb-4">
                                                <div className="flex size-9 items-center justify-center rounded-lg bg-muted/70 text-foreground/80 border border-border">
                                                    <Icon
                                                        className="size-4"
                                                        strokeWidth={1.5}
                                                    />
                                                </div>
                                                <span className="text-xs font-mono text-muted-foreground">
                                                    {service.tag}
                                                </span>
                                            </div>
                                            <h3 className="text-base font-medium text-foreground">
                                                {service.title}
                                            </h3>
                                            <p className="text-sm text-muted-foreground mt-2 leading-relaxed">
                                                {service.description}
                                            </p>
                                        </div>

                                        <div className="pt-4 border-t border-border/70 flex items-center justify-between gap-3 text-xs">
                                            <span className="text-muted-foreground">
                                                Lead:{" "}
                                                <span className="font-medium text-foreground">
                                                    {service.doctor}
                                                </span>
                                            </span>
                                            <a
                                                href="#booking"
                                                className="text-[#0369a1] dark:text-sky-400 font-medium hover:underline inline-flex items-center gap-1"
                                                onClick={() => {
                                                    setBookingData((prev) => ({
                                                        ...prev,
                                                        service: service.title,
                                                        doctor: service.doctor,
                                                    }));
                                                }}
                                            >
                                                <span>Book</span>
                                                <ArrowRightIcon
                                                    className="size-4"
                                                    strokeWidth={1.5}
                                                />
                                            </a>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </section>

                {/* Specialists Section */}
                <section
                    id="specialists"
                    className="py-16 sm:py-20 border-b border-border bg-background"
                >
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div className="max-w-2xl mb-12">
                            <p className="text-xs font-medium text-muted-foreground mb-2">
                                Medical team
                            </p>
                            <h2 className="text-2xl sm:text-3xl font-medium tracking-[-0.02em] text-foreground leading-[1.15]">
                                Attending clinic specialists
                            </h2>
                            <p className="mt-3 text-sm sm:text-base text-muted-foreground leading-relaxed">
                                Choose a doctor to load their consultation
                                schedule in the booking form.
                            </p>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                            {doctorList.map((doc) => {
                                const initials = getDoctorInitials(doc.name);
                                const displayName = doc.name;
                                const cleanName = displayName.replace(
                                    /^Dr\.?\s+/i,
                                    "",
                                );
                                const firstName =
                                    cleanName.split(" ")[0] || displayName;

                                return (
                                    <div
                                        key={doc.id || doc.name}
                                        className="flex flex-col justify-between p-6 rounded-2xl border border-border bg-card gap-5"
                                    >
                                        <div>
                                            <div className="flex items-center justify-between mb-4">
                                                <div className="flex size-12 items-center justify-center rounded-xl bg-muted border border-border text-sm font-medium text-foreground">
                                                    {initials}
                                                </div>
                                                <span className="inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                                                    <span className="size-1.5 rounded-full bg-emerald-600" />
                                                    Accepting visits
                                                </span>
                                            </div>
                                            <h3 className="font-medium text-base text-foreground">
                                                {displayName}
                                            </h3>
                                            <p className="text-sm text-muted-foreground mt-1">
                                                {doc.specialty ||
                                                    "Clinic Specialist"}
                                            </p>
                                            <p className="text-xs font-mono text-muted-foreground mt-2 tabular-nums">
                                                {doc.room || "Suite 1"}
                                            </p>
                                        </div>

                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="h-9 rounded-lg text-xs font-medium w-full cursor-pointer transition-colors duration-150 hover:bg-muted"
                                            render={<a href="#booking" />}
                                            onClick={() => {
                                                setBookingData((prev) => ({
                                                    ...prev,
                                                    doctor: doc.name,
                                                    service:
                                                        doc.specialty ||
                                                        prev.service,
                                                }));
                                            }}
                                        >
                                            Book with {firstName}
                                        </Button>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </section>

                {/* Patient Feedback Section */}
                <section
                    id="reviews"
                    className="py-16 sm:py-20 border-b border-border bg-muted/25"
                >
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div className="max-w-2xl mb-12">
                            <p className="text-xs font-medium text-muted-foreground mb-2">
                                Patient feedback
                            </p>
                            <h2 className="text-2xl sm:text-3xl font-medium tracking-[-0.02em] text-foreground leading-[1.15]">
                                Recent visit notes from patients
                            </h2>
                            <p className="mt-3 text-sm sm:text-base text-muted-foreground leading-relaxed">
                                Comments shared after online bookings and
                                outpatient consultations.
                            </p>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                            {TESTIMONIALS.map((t) => (
                                <blockquote
                                    key={t.name}
                                    className="p-6 rounded-2xl border border-border bg-card flex flex-col justify-between gap-5"
                                >
                                    <div>
                                        <div
                                            className="flex items-center gap-1 mb-3"
                                            aria-label={`${t.rating} out of 5 stars`}
                                        >
                                            {[...Array(t.rating)].map(
                                                (_, i) => (
                                                    <StarIcon
                                                        key={i}
                                                        className="size-4 fill-amber-500 text-amber-500"
                                                        strokeWidth={1.5}
                                                    />
                                                ),
                                            )}
                                        </div>
                                        <p className="text-sm text-foreground/90 leading-relaxed">
                                            &ldquo;{t.text}&rdquo;
                                        </p>
                                    </div>
                                    <footer className="pt-4 border-t border-border/70 flex items-center justify-between gap-3 text-xs">
                                        <div>
                                            <p className="font-medium text-foreground">
                                                {t.name}
                                            </p>
                                            <p className="text-muted-foreground mt-0.5">
                                                {t.service}
                                            </p>
                                        </div>
                                        <span className="text-muted-foreground font-mono">
                                            {t.date}
                                        </span>
                                    </footer>
                                </blockquote>
                            ))}
                        </div>
                    </div>
                </section>

                {/* Contact & Operating Hours Section */}
                <section
                    id="contact"
                    className="py-16 sm:py-20 bg-background border-b border-border"
                >
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div className="flex items-start gap-4 p-6 rounded-2xl border border-border bg-card">
                                <div className="size-10 rounded-lg bg-muted/70 text-foreground/80 border border-border flex items-center justify-center shrink-0">
                                    <PhoneIcon
                                        className="size-4"
                                        strokeWidth={1.5}
                                    />
                                </div>
                                <div className="flex flex-col gap-1">
                                    <h3 className="font-medium text-sm text-foreground">
                                        Reception desk
                                    </h3>
                                    <p className="text-xs text-muted-foreground">
                                        Direct clinic telephone
                                    </p>
                                    <a
                                        href="tel:+15552345678"
                                        className="text-sm font-medium text-foreground tabular-nums hover:underline mt-0.5"
                                    >
                                        +1 (555) 234-5678
                                    </a>
                                    <p className="text-xs text-muted-foreground mt-1">
                                        Answered during clinic hours
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-start gap-4 p-6 rounded-2xl border border-border bg-card">
                                <div className="size-10 rounded-lg bg-muted/70 text-foreground/80 border border-border flex items-center justify-center shrink-0">
                                    <ClockIcon
                                        className="size-4"
                                        strokeWidth={1.5}
                                    />
                                </div>
                                <div className="flex flex-col gap-1">
                                    <h3 className="font-medium text-sm text-foreground">
                                        Operating hours
                                    </h3>
                                    <p className="text-xs text-muted-foreground tabular-nums mt-0.5">
                                        Mon–Fri: 8:00 AM – 7:00 PM
                                    </p>
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        Saturday: 9:00 AM – 4:00 PM
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Sunday: Urgent appointments only
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-start gap-4 p-6 rounded-2xl border border-border bg-card">
                                <div className="size-10 rounded-lg bg-muted/70 text-foreground/80 border border-border flex items-center justify-center shrink-0">
                                    <MapPinIcon
                                        className="size-4"
                                        strokeWidth={1.5}
                                    />
                                </div>
                                <div className="flex flex-col gap-1">
                                    <h3 className="font-medium text-sm text-foreground">
                                        Clinic address
                                    </h3>
                                    <p className="text-xs text-muted-foreground mt-0.5">
                                        Smart Tech Medical Tower
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Suite 400, 750 Health Science Blvd
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Patient parking on site
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {/* Footer */}
                <footer className="py-10 bg-[#07080d] text-[#eef0f5] text-xs border-t border-white/[0.08]">
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 flex flex-col md:flex-row items-center justify-between gap-6">
                        <div className="flex flex-col sm:flex-row items-center gap-4">
                            <BrandLogo size="sm" variant="light" />
                            <span className="text-[#7a8296] text-xs">
                                &copy; {new Date().getFullYear()} Smart Tech
                                Medical Clinic
                            </span>
                        </div>
                        <div className="flex flex-wrap items-center justify-center gap-6 text-[#a3a9b8] text-xs">
                            <a
                                href="#booking"
                                className="hover:text-[#eef0f5] transition-colors duration-150"
                            >
                                Book online
                            </a>
                            <a
                                href="#facilities"
                                className="hover:text-[#eef0f5] transition-colors duration-150"
                            >
                                Facilities
                            </a>
                            <a
                                href="#services"
                                className="hover:text-[#eef0f5] transition-colors duration-150"
                            >
                                Services
                            </a>
                            <a
                                href="#specialists"
                                className="hover:text-[#eef0f5] transition-colors duration-150"
                            >
                                Specialists
                            </a>
                            <a
                                href="#reviews"
                                className="hover:text-[#eef0f5] transition-colors duration-150"
                            >
                                Feedback
                            </a>
                            <Link
                                href={auth?.user ? "/dashboard" : "/login"}
                                prefetch
                                className="text-[#eef0f5] font-medium hover:underline"
                            >
                                Staff portal
                            </Link>
                        </div>
                    </div>
                </footer>
            </div>
        </>
    );
}
