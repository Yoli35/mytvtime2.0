let self = null;
export class CopyText {
    constructor() {
        self = this;
        this.initCopyText();
    }

    initCopyText() {
        const textDivs = document.querySelectorAll('.copy-text');
        textDivs.forEach(textDiv => {
            textDiv.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                const mousePosition = { x: e.clientX, y: e.clientY };
                const text = textDiv.innerText;
                console.log(text);
                navigator.clipboard.writeText(text).then(() => {
                    self.copied(mousePosition);
                });
            });
        });
    }

    copied(mousePosition) {
        const copiedDiv = document.createElement('div');
        copiedDiv.classList.add('copied');
        copiedDiv.innerText = 'Copied!';
        copiedDiv.style.left = mousePosition.x - 16 + 'px';
        copiedDiv.style.top = mousePosition.y - 16 + 'px';
        copiedDiv.classList.add('show');
        copiedDiv.classList.add('active');
        document.querySelector('.container-fluid').appendChild(copiedDiv);
        setTimeout(() => {
            copiedDiv.remove();
        }, 1000);
    }
}