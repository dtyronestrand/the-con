import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Button } from "./Button.vue"

export const buttonVariants = cva(
  "lc-btn [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 [&_svg]:shrink-0",
  {
    variants: {
      variant: {
        default: "lc-btn--primary",
        destructive: "lc-btn--danger",
        outline: "lc-btn--quiet",
        secondary: "",
        tertiary: "lc-btn--tertiary",
        ghost: "bg-transparent text-ink hover:bg-surface-200",
        link: "min-w-0 bg-transparent px-0 text-action underline underline-offset-4",
      },
      shape: {
        pill: "lc-btn--pill",
        block: "",
        "cap-left": "lc-btn--cap-left",
        "cap-right": "lc-btn--cap-right",
      },
      size: {
        "default": "",
        "sm": "lc-btn--compact",
        "lg": "",
        "icon": "size-11 min-w-0 items-center justify-center p-0",
        "icon-sm": "size-8 min-w-0 items-center justify-center p-0",
        "icon-lg": "size-11 min-w-0 items-center justify-center p-0",
      },
    },
    defaultVariants: {
      variant: "default",
      shape: "pill",
      size: "default",
    },
  },
)
export type ButtonVariants = VariantProps<typeof buttonVariants>
