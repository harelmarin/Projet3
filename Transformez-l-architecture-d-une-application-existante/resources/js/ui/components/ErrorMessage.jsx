export default function ErrorMessage({ message }) {
    if (!message) {
        return null;
    }

    return <p role="alert" className="text-sm text-red-600">{message}</p>;
}
