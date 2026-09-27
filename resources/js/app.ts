import { createInertiaApp } from "@inertiajs/vue3";
import { initializeTheme } from "@/composables/useAppearance";
import AppLayout from "@/layouts/AppLayout.vue";
import AuthLayout from "@/layouts/AuthLayout.vue";
import AuthSplitLayout from "@/layouts/auth/AuthSplitLayout.vue";
import SettingsLayout from "@/layouts/settings/Layout.vue";
import { initializeFlashToast } from "@/lib/flashToast";

const appName = "PrimaPOS";

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === "Welcome":
                return null;
            case name === "auth/Login":
            case name === "auth/Register":
                return AuthSplitLayout;
            case name.startsWith("auth/"):
                return AuthLayout;
            case name.startsWith("legal/"):
                return null;
            case name.startsWith("onboarding/"):
                return null;
            case name === "settings/Index":
            case name === "settings/Subscription":
                return AppLayout;
            case name.startsWith("settings/"):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        color: "#4B5563",
    },
});

initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
