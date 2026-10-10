import {
    ArrowDownToLine,
    BadgeDollarSign,
    BadgePercent,
    Ban,
    BarChart3,
    Boxes,
    Calculator,
    ClockCheck,
    CreditCard,
    FileX2,
    Package,
    PackageCheck,
    PackageOpen,
    Percent,
    ReceiptText,
    Scale,
    ShoppingCart,
    TrendingUp,
    TriangleAlert,
    Trophy,
    Undo2,
    WalletCards,
} from '@lucide/vue';
import type { Component } from 'vue';

const icons: Record<string, Component> = {
    ArrowDownToLine,
    BadgeDollarSign,
    BadgePercent,
    Ban,
    BarChart3,
    Boxes,
    Calculator,
    ClockCheck,
    CreditCard,
    FileX2,
    Package,
    PackageCheck,
    PackageOpen,
    Percent,
    ReceiptText,
    Scale,
    ShoppingCart,
    TrendingUp,
    TriangleAlert,
    Trophy,
    Undo2,
    WalletCards,
};

export function resolveReportIcon(name: string): Component {
    return icons[name] ?? BarChart3;
}
