type InputErrorProps = {
    id?: string;
    message?: string;
};

export function InputError({ id, message }: InputErrorProps) {
    if (!message) {
        return null;
    }

    return (
        <p
            id={id}
            role="alert"
            className="text-xs font-medium text-destructive"
        >
            {message}
        </p>
    );
}
