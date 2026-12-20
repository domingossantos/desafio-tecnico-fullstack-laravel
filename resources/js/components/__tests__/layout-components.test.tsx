import { render, screen } from '@testing-library/react';
import { FileText, Inbox } from 'lucide-react';
import { describe, expect, it } from 'vitest';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { PollingIndicator } from '@/components/polling-indicator';
import { SectionCard } from '@/components/section-card';
import { StatCard } from '@/components/stat-card';

describe('PageHeader', () => {
    it('renderiza eyebrow, título h1, descrição, volta, meta e ações', () => {
        render(
            <PageHeader
                eyebrow="Reembolsos"
                title="Novo pedido"
                description="Descreva as despesas do pedido"
                back={{ href: '/reembolsos', label: 'Voltar' }}
                meta={<span>Protocolo 123</span>}
                actions={<button type="button">Salvar rascunho</button>}
            />,
        );

        expect(
            screen.getByRole('heading', { level: 1, name: 'Novo pedido' }),
        ).toBeInTheDocument();
        expect(screen.getByText('Reembolsos')).toBeInTheDocument();
        expect(
            screen.getByText('Descreva as despesas do pedido'),
        ).toBeInTheDocument();
        expect(screen.getByText('Protocolo 123')).toBeInTheDocument();

        const backLink = screen.getByRole('link', { name: 'Voltar' });

        expect(backLink).toHaveAttribute('href', '/reembolsos');
        expect(
            screen.getByRole('button', { name: 'Salvar rascunho' }),
        ).toBeInTheDocument();
    });

    it('omite elementos opcionais quando não informados', () => {
        render(<PageHeader title="Somente título" />);

        expect(
            screen.getByRole('heading', {
                level: 1,
                name: 'Somente título',
            }),
        ).toBeInTheDocument();
        expect(screen.queryByRole('link')).not.toBeInTheDocument();
    });
});

describe('SectionCard', () => {
    it('renderiza cabeçalho h2, ação, conteúdo e rodapé', () => {
        const { container } = render(
            <SectionCard
                title="Despesas"
                description="Itens incluídos no pedido"
                icon={FileText}
                action={<button type="button">Adicionar</button>}
                footer={<span>Total: R$ 0,00</span>}
            >
                <p>Conteúdo da seção</p>
            </SectionCard>,
        );

        expect(
            screen.getByRole('heading', { level: 2, name: 'Despesas' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText('Itens incluídos no pedido'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Adicionar' }),
        ).toBeInTheDocument();
        expect(screen.getByText('Conteúdo da seção')).toBeInTheDocument();
        expect(screen.getByText('Total: R$ 0,00')).toBeInTheDocument();

        const iconWrapper = container.querySelector(
            '[data-slot="section-card"] [aria-hidden="true"]',
        );

        expect(iconWrapper).toBeInTheDocument();
        expect(iconWrapper?.querySelector('svg')).toBeInTheDocument();
    });

    it('renderiza apenas o conteúdo quando não há cabeçalho nem rodapé', () => {
        const { container } = render(
            <SectionCard>
                <p>Sem cabeçalho</p>
            </SectionCard>,
        );

        expect(screen.getByText('Sem cabeçalho')).toBeInTheDocument();
        expect(screen.queryByRole('heading')).not.toBeInTheDocument();
        expect(
            container.querySelector('[data-slot="section-card"]'),
        ).toBeInTheDocument();
    });
});

describe('StatCard', () => {
    it('renderiza label, valor, dica e ícone decorativo', () => {
        const { container } = render(
            <StatCard
                label="Total do pedido"
                value="R$ 1.234,56"
                hint="Atualizado há 5 segundos"
                icon={FileText}
                tone="success"
                valueTone="success"
            />,
        );

        expect(screen.getByText('Total do pedido')).toBeInTheDocument();
        expect(screen.getByText('R$ 1.234,56')).toBeInTheDocument();
        expect(
            screen.getByText('Atualizado há 5 segundos'),
        ).toBeInTheDocument();

        const card = container.querySelector('[data-slot="stat-card"]');
        const iconWrapper = card?.querySelector('[aria-hidden="true"]');

        expect(iconWrapper).toBeInTheDocument();
        expect(iconWrapper?.querySelector('svg')).toBeInTheDocument();
        expect(screen.getByText('R$ 1.234,56')).toHaveClass(
            'text-success-soft-foreground',
            'tabular-nums',
        );
    });
});

describe('EmptyState', () => {
    it('renderiza ícone, título h2, descrição e ações', () => {
        const { container } = render(
            <EmptyState
                icon={Inbox}
                title="Nenhuma despesa"
                description="Adicione a primeira despesa para continuar"
                action={<button type="button">Nova despesa</button>}
                secondaryAction={<button type="button">Importar</button>}
            />,
        );

        expect(
            screen.getByRole('heading', { level: 2, name: 'Nenhuma despesa' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText('Adicione a primeira despesa para continuar'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Nova despesa' }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Importar' }),
        ).toBeInTheDocument();

        const iconWrapper = container.querySelector(
            '[data-slot="empty-state"] [aria-hidden="true"]',
        );

        expect(iconWrapper).toBeInTheDocument();
        expect(iconWrapper?.querySelector('svg')).toBeInTheDocument();
    });

    it('permite configurar o nível do heading', () => {
        render(
            <EmptyState icon={Inbox} title="Lista vazia" headingLevel="h3" />,
        );

        expect(
            screen.getByRole('heading', { level: 3, name: 'Lista vazia' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('heading', { level: 2 }),
        ).not.toBeInTheDocument();
    });
});

describe('PollingIndicator', () => {
    it('mostra indicador ativo com label e atualização', () => {
        const { container } = render(
            <PollingIndicator updatedLabel="Atualizado há 10s" />,
        );

        const indicator = container.querySelector(
            '[data-slot="polling-indicator"]',
        );

        expect(indicator).toHaveAttribute('data-active', 'true');
        expect(indicator).toHaveTextContent(
            'Atualização automática · Atualizado há 10s',
        );
        expect(
            indicator?.querySelector('[aria-hidden="true"]'),
        ).toBeInTheDocument();

        const status = screen.getByRole('status');

        expect(status).toHaveTextContent('Atualizado há 10s');
        expect(status).toHaveAttribute('aria-live', 'polite');
    });

    it('quando inativo mostra updatedLabel ou nada quando ausente', () => {
        const { container, rerender } = render(
            <PollingIndicator active={false} updatedLabel="Atualizado agora" />,
        );

        expect(screen.getByRole('status')).toHaveTextContent(
            'Atualizado agora',
        );
        expect(
            container.querySelector('[data-slot="polling-indicator"]'),
        ).toHaveAttribute('data-active', 'false');

        rerender(<PollingIndicator active={false} />);

        expect(container).toBeEmptyDOMElement();
    });
});
