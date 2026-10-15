/** Builds comment display using text nodes only, never visitor-provided HTML. */
export function commentItem(comment) {
    const item = document.createElement('li'); const article = document.createElement('article');
    const author = document.createElement('strong'); author.textContent = comment.authorName;
    const time = document.createElement('time'); time.dateTime = comment.createdAt;
    time.textContent = new Date(comment.createdAt).toLocaleString(document.documentElement?.lang || 'de-DE');
    const heading = document.createElement('header'); heading.append(author, time);
    const text = document.createElement('p'); text.className = 'comment-text'; text.textContent = comment.body;
    article.append(heading, text); item.append(article); return { item, article };
}

export function actionButton(label, action) {
    const button = document.createElement('button'); button.type = 'button';
    button.className = 'button button-secondary'; button.textContent = label; button.addEventListener('click', action);
    return button;
}
