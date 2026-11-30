export default function StatusMessage({ message }) {
    if (!message) {
        return null;
    }

    return <p role="status" className="text-sm text-green-600">{message}</p>;
}
