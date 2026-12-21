export const fusoHorario = 'America/Sao_Paulo';

export const formatadorData = new Intl.DateTimeFormat('pt-BR', {
    dateStyle: 'short',
    timeZone: fusoHorario,
});
export const formatadorDataCivil = new Intl.DateTimeFormat('sv-SE', {
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    timeZone: fusoHorario,
});
