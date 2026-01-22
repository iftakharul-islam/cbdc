import React, { forwardRef } from 'react';
import { clsx } from 'clsx';

interface CheckboxProps extends Omit<React.InputHTMLAttributes<HTMLInputElement>, 'type'> {
  label: string;
}

const Checkbox = forwardRef<HTMLInputElement, CheckboxProps>(
  ({ label, className, id, ...props }, ref) => {
    const checkboxId = id || `checkbox-${Math.random().toString(36).substr(2, 9)}`;

    return (
      <label
        htmlFor={checkboxId}
        className={clsx(
          'flex items-center gap-2 cursor-pointer group',
          className
        )}
      >
        <input
          ref={ref}
          type="checkbox"
          id={checkboxId}
          className={clsx(
            'w-4 h-4 rounded border-slate-600 bg-slate-700',
            'text-primary-600 focus:ring-primary-500 focus:ring-offset-slate-800',
            'cursor-pointer'
          )}
          {...props}
        />
        <span className="text-sm text-slate-300 group-hover:text-white transition-colors">
          {label}
        </span>
      </label>
    );
  }
);

Checkbox.displayName = 'Checkbox';

export default Checkbox;
