export default function PageHeader({ title, description }) {
    return (
        <header>
            <h1 className="text-xl font-bold">{title}</h1>
            <p className="text-sm text-zinc-500">{description}</p>
        </header>
    );
}
